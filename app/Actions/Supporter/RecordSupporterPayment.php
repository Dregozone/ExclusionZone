<?php

namespace App\Actions\Supporter;

use App\Models\SupporterPayment;
use App\Models\User;
use App\SupporterPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RecordSupporterPayment
{
    public function __construct(private GrantSupporterCosmetics $grantSupporterCosmetics) {}

    /**
     * Count a payment Stripe confirmed, once however often Stripe tells us about it: the membership runs until
     * the end of what was paid for, or for good, and the cosmetics it earns are handed over.
     */
    public function __invoke(
        User $user,
        SupporterPlan $plan,
        string $stripeReference,
        int $amount,
        string $currency,
        ?CarbonInterface $coversUntil = null,
        ?string $stripePaymentIntent = null,
    ): void {
        DB::transaction(function () use ($user, $plan, $stripeReference, $amount, $currency, $coversUntil, $stripePaymentIntent): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            $payment = SupporterPayment::query()->firstOrCreate(['stripe_reference' => $stripeReference], [
                'user_id' => $user->id,
                'plan' => $plan,
                'stripe_payment_intent' => $stripePaymentIntent,
                'amount' => $amount,
                'currency' => $currency,
                'covers_until' => $coversUntil,
            ]);

            if (! $payment->wasRecentlyCreated) {
                return;
            }

            if ($plan === SupporterPlan::Lifetime) {
                $user->lifetime_supporter_at ??= now();
            } else {
                $activeUntil = $coversUntil->addDays((int) config('supporters.grace_days'));
                $user->premium_until = $user->premium_until?->isAfter($activeUntil) ? $user->premium_until : $activeUntil;
            }

            $user->save();
            ($this->grantSupporterCosmetics)($user);
        });
    }
}
