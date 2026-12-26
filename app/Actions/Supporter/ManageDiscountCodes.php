<?php

namespace App\Actions\Supporter;

use App\Models\DiscountCode;
use App\Models\DiscountCodeClaim;
use App\Models\User;
use App\SupporterPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;

/**
 * Discount codes: we decide who may use one, and Stripe takes the discount off.
 */
class ManageDiscountCodes
{
    /**
     * The code if it exists and still works, whatever its case.
     */
    public function find(?string $code): ?DiscountCode
    {
        $discountCode = DiscountCode::query()->where('code', Str::upper(trim((string) $code)))->first();

        return $discountCode?->isUsable() ? $discountCode : null;
    }

    /**
     * Save the code for the survivor's checkout. Returns false when they have already paid with it.
     */
    public function claim(User $user, DiscountCode $discountCode): bool
    {
        $claim = DiscountCodeClaim::query()->firstOrCreate(['discount_code_id' => $discountCode->id, 'user_id' => $user->id]);

        if ($claim->paid_at !== null) {
            return false;
        }

        // The code entered last is the one used
        $claim->touch();

        return true;
    }

    /**
     * The discount the survivor gets at checkout: the last code they entered that still works and they haven't paid with.
     */
    public function activeFor(User $user): ?DiscountCode
    {
        return DiscountCodeClaim::query()
            ->with('discountCode')
            ->where('user_id', $user->id)
            ->whereNull('paid_at')
            ->latest('updated_at')
            ->latest('id')
            ->get()
            ->pluck('discountCode')
            ->first(fn (DiscountCode $discountCode): bool => $discountCode->isUsable());
    }

    /**
     * Stripe confirmed a payment made with this code.
     */
    public function recordPayment(User $user, string|int|null $discountCodeId): void
    {
        if ($discountCodeId === null) {
            return;
        }

        DiscountCodeClaim::query()
            ->where('user_id', $user->id)
            ->where('discount_code_id', $discountCodeId)
            ->whereNull('paid_at')
            ->update(['paid_at' => now()]);
    }

    /**
     * Make a code, with a Stripe coupon for each plan it works on.
     *
     * @param  list<SupporterPlan>  $plans
     */
    public function create(string $code, ?string $note, float $percentOff, ?int $months, array $plans, ?int $maxUses, ?CarbonInterface $expiresAt): DiscountCode
    {
        $code = Str::upper($code);
        $coupons = [];

        foreach ($plans as $plan) {
            $coupons[$plan->value] = Cashier::stripe()->coupons->create([
                // Stripe allows 40 characters
                'name' => Str::limit("{$code} ({$plan->value})", 40, ''),
                'percent_off' => $percentOff,
                ...$this->duration($plan, $months),
            ])->id;
        }

        return DiscountCode::query()->create([
            'code' => $code,
            'note' => $note,
            'percent_off' => $percentOff,
            'months' => $months,
            'stripe_coupons' => $coupons,
            'max_uses' => $maxUses,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * How long Stripe keeps taking the discount off. Up to 12 months is one payment on the yearly plan.
     *
     * @return array{duration: string, duration_in_months?: int}
     */
    private function duration(SupporterPlan $plan, ?int $months): array
    {
        return match (true) {
            $plan === SupporterPlan::Lifetime, $months !== null && $months <= $plan->months() => ['duration' => 'once'],
            $months === null => ['duration' => 'forever'],
            default => ['duration' => 'repeating', 'duration_in_months' => $months],
        };
    }
}
