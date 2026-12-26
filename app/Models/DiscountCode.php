<?php

namespace App\Models;

use App\SupporterPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A code that takes a percentage off a supporter membership. Codes are never edited: stop one and make another.
 */
class DiscountCode extends Model
{
    protected $fillable = [
        'code',
        'note',
        'percent_off',
        'months',
        'stripe_coupons',
        'max_uses',
        'expires_at',
        'stopped_at',
    ];

    protected function casts(): array
    {
        return [
            'percent_off' => 'decimal:2',
            'months' => 'integer',
            'stripe_coupons' => 'array',
            'max_uses' => 'integer',
            'expires_at' => 'immutable_datetime',
            'stopped_at' => 'immutable_datetime',
        ];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(DiscountCodeClaim::class);
    }

    public function isUsable(): bool
    {
        return $this->stopped_at === null
            && ! $this->expires_at?->isPast()
            && ($this->max_uses === null || $this->claims()->whereNotNull('paid_at')->count() < $this->max_uses);
    }

    public function couponFor(SupporterPlan $plan): ?string
    {
        return $this->stripe_coupons[$plan->value] ?? null;
    }

    /**
     * What the code gives, e.g. "25% off for 12 months (yearly only)".
     */
    public function offer(): string
    {
        $plans = array_keys($this->stripe_coupons);

        $duration = match (true) {
            $plans === [SupporterPlan::Lifetime->value] => '',
            $this->months === null => ' for as long as you support',
            $this->months === 1 => ' your first payment',
            default => " for {$this->months} months",
        };

        return (float) $this->percent_off.'% off'.$duration
            .(count($plans) < count(SupporterPlan::cases()) ? ' ('.implode(' and ', $plans).' only)' : '');
    }
}
