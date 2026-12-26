<?php

namespace App\Listeners;

use App\Actions\Supporter\EndSupporterBilling;
use App\Actions\Supporter\ManageDiscountCodes;
use App\Actions\Supporter\RecordSupporterPayment;
use App\Actions\Supporter\RefundLifetimeSupport;
use App\Models\User;
use App\SupporterPlan;
use Carbon\CarbonImmutable;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Turns Stripe's confirmed payments into supporter membership. Cashier has already checked each message's
 * signature and keeps its own record of subscriptions; this decides what the survivor gets. A failure here is
 * answered with an error, so Stripe sends the message again later.
 */
class SyncSupporterMembership
{
    public function __construct(
        private RecordSupporterPayment $recordSupporterPayment,
        private RefundLifetimeSupport $refundLifetimeSupport,
        private EndSupporterBilling $endSupporterBilling,
        private ManageDiscountCodes $manageDiscountCodes,
    ) {}

    public function handle(WebhookReceived $event): void
    {
        $object = $event->payload['data']['object'] ?? [];

        match ($event->payload['type'] ?? null) {
            'invoice.paid' => $this->subscriptionPaid($object),
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->lifetimePaid($object),
            'customer.subscription.deleted' => $this->subscriptionEnded($object),
            'charge.refunded' => $this->refunded($object),
            default => null,
        };
    }

    /**
     * The first payment or a renewal. The plan is read from the period paid for, because the plan of a running
     * subscription can be changed in Stripe.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function subscriptionPaid(array $invoice): void
    {
        $user = $this->supporter($invoice, $invoice['parent']['subscription_details']['metadata'] ?? []);
        $period = collect($invoice['lines']['data'] ?? [])->pluck('period')->sortByDesc('end')->first();

        if ($user === null || $period === null) {
            return;
        }

        $start = CarbonImmutable::createFromTimestamp($period['start']);
        $end = CarbonImmutable::createFromTimestamp($period['end']);

        ($this->recordSupporterPayment)(
            $user,
            $start->diffInDays($end) > 180 ? SupporterPlan::Yearly : SupporterPlan::Monthly,
            $invoice['id'],
            (int) $invoice['amount_paid'],
            $invoice['currency'],
            coversUntil: $end,
        );

        $this->manageDiscountCodes->recordPayment($user, $invoice['parent']['subscription_details']['metadata']['discount_code'] ?? null);
    }

    /**
     * Some payment methods confirm later, so only a paid session counts.
     *
     * @param  array<string, mixed>  $session
     */
    private function lifetimePaid(array $session): void
    {
        $user = $this->supporter($session, $session['metadata'] ?? []);

        if ($user === null || ($session['metadata']['plan'] ?? null) !== SupporterPlan::Lifetime->value || $session['payment_status'] !== 'paid') {
            return;
        }

        ($this->recordSupporterPayment)(
            $user,
            SupporterPlan::Lifetime,
            $session['id'],
            (int) $session['amount_total'],
            $session['currency'],
            stripePaymentIntent: $session['payment_intent'] ?? null,
        );

        $this->manageDiscountCodes->recordPayment($user, $session['metadata']['discount_code'] ?? null);

        // They have nothing more to pay, so a running membership must not renew.
        $this->endSupporterBilling->atPeriodEnd($user);
    }

    /**
     * Cancelled, or given up on after failed payments. Nothing they received is taken away.
     *
     * @param  array<string, mixed>  $subscription
     */
    private function subscriptionEnded(array $subscription): void
    {
        $user = $this->supporter($subscription, $subscription['metadata'] ?? []);
        $endedAt = CarbonImmutable::createFromTimestamp($subscription['ended_at'] ?? now()->getTimestamp());

        if ($user === null
            || ! $user->premium_until?->isAfter($endedAt)
            || $user->subscriptions()->active()->where('stripe_id', '!=', $subscription['id'])->exists()) {
            return;
        }

        $user->forceFill(['premium_until' => $endedAt])->save();
    }

    /**
     * @param  array<string, mixed>  $charge
     */
    private function refunded(array $charge): void
    {
        if (($charge['refunded'] ?? false) && filled($charge['payment_intent'] ?? null)) {
            ($this->refundLifetimeSupport)($charge['payment_intent']);
        }
    }

    /**
     * The survivor a Stripe object belongs to, or null when it isn't about supporter membership.
     *
     * @param  array<string, mixed>  $object
     * @param  array<string, mixed>  $metadata
     */
    private function supporter(array $object, array $metadata): ?User
    {
        if (($metadata['type'] ?? null) !== User::SUPPORTER_SUBSCRIPTION) {
            return null;
        }

        /** @var User|null */
        return Cashier::findBillable($object['customer'] ?? null);
    }
}
