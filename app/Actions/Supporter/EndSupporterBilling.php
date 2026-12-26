<?php

namespace App\Actions\Supporter;

use App\Models\User;
use Laravel\Cashier\Subscription;

class EndSupporterBilling
{
    /**
     * Stop every running subscription at the end of what is already paid for.
     */
    public function atPeriodEnd(User $user): void
    {
        $user->subscriptions()->active()->get()
            ->reject(fn (Subscription $subscription): bool => $subscription->canceled())
            ->each(fn (Subscription $subscription) => $subscription->cancel());
    }

    /**
     * Stop every subscription that could still charge the survivor, right now.
     */
    public function immediately(User $user): void
    {
        $user->subscriptions()->get()
            ->reject(fn (Subscription $subscription): bool => $subscription->ended())
            ->each(fn (Subscription $subscription) => $subscription->cancelNow());
    }
}
