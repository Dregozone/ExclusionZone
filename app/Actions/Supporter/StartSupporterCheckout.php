<?php

namespace App\Actions\Supporter;

use App\Models\User;
use App\SupporterPlan;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Cashier\Checkout;

class StartSupporterCheckout
{
    public function __construct(private ManageDiscountCodes $manageDiscountCodes) {}

    /**
     * Whether payments are set up. Without the webhook secret Stripe's messages can't be trusted, so nobody
     * could receive what they paid for.
     */
    public static function isOpen(): bool
    {
        return filled(config('cashier.secret')) && filled(config('cashier.webhook.secret'));
    }

    /**
     * Send the survivor to Stripe to pay. Nothing is unlocked here; that waits for Stripe to confirm the payment.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, SupporterPlan $plan): Checkout
    {
        if (! self::isOpen()) {
            throw new AuthorizationException('Supporter memberships are not open yet.');
        }

        if ($user->lifetime_supporter_at !== null) {
            throw new AuthorizationException('You already support the Zone for life. Thank you!');
        }

        if ($plan !== SupporterPlan::Lifetime && $user->subscribed(User::SUPPORTER_SUBSCRIPTION)) {
            throw new AuthorizationException('You already have a membership. To switch plan, cancel it in your supporter settings and pick the new one when it ends.');
        }

        $discountCode = $this->manageDiscountCodes->activeFor($user);
        $coupon = $discountCode?->couponFor($plan);

        $metadata = [
            'type' => User::SUPPORTER_SUBSCRIPTION,
            'plan' => $plan->value,
            ...($coupon === null ? [] : ['discount_code' => (string) $discountCode->id]),
        ];

        return $user->checkout([[
            'quantity' => 1,
            'price_data' => [
                'currency' => config('cashier.currency'),
                'unit_amount' => $plan->amount(),
                'product_data' => ['name' => config('app.name')." supporter: {$plan->label()}"],
                ...($plan->interval() === null ? [] : ['recurring' => ['interval' => $plan->interval()]]),
            ],
        ]], [
            'mode' => $plan->interval() === null ? 'payment' : 'subscription',
            'metadata' => $metadata,
            ...($coupon === null ? [] : ['discounts' => [['coupon' => $coupon]]]),
            ...($plan->interval() === null ? [] : ['subscription_data' => ['metadata' => $metadata]]),
            'success_url' => route('supporter.edit', ['checkout' => 'done']),
            'cancel_url' => route('supporters'),
        ]);
    }
}
