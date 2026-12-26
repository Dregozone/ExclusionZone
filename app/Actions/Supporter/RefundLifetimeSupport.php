<?php

namespace App\Actions\Supporter;

use App\Models\PremiumCosmetic;
use App\Models\SupporterPayment;
use App\Models\User;
use App\SupporterPlan;
use Illuminate\Support\Facades\DB;

class RefundLifetimeSupport
{
    /**
     * A fully refunded lifetime payment is undone: the membership ends and what it unlocked goes back, unless
     * another payment or a complimentary membership earned it too.
     */
    public function __invoke(string $stripePaymentIntent): void
    {
        DB::transaction(function () use ($stripePaymentIntent): void {
            $payment = SupporterPayment::query()
                ->kept()
                ->where('plan', SupporterPlan::Lifetime)
                ->where('stripe_payment_intent', $stripePaymentIntent)
                ->first();

            if ($payment === null) {
                return;
            }

            $user = User::query()->lockForUpdate()->findOrFail($payment->user_id);
            $payment->update(['refunded_at' => now()]);

            if ($user->supporterPayments()->kept()->where('plan', SupporterPlan::Lifetime)->exists()) {
                return;
            }

            $user->forceFill(['lifetime_supporter_at' => null])->save();

            $unearnedIds = PremiumCosmetic::query()
                ->forSupporters()
                ->where(fn ($query) => $query->where('lifetime_only', true)->orWhere('months_required', '>', $user->monthsOfSupport()))
                ->pluck('id');

            $user->cosmetics()->detach($unearnedIds);

            foreach (PremiumCosmetic::LOADOUT_COLUMNS as $column) {
                $user->cosmeticLoadout()->whereIn($column, $unearnedIds)->update([$column => null]);
                $user->cosmeticPresets()->whereIn($column, $unearnedIds)->update([$column => null]);
            }
        });
    }
}
