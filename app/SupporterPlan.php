<?php

namespace App;

use Illuminate\Support\Number;

/**
 * The ways to support the Zone. Prices are in config/supporters.php.
 */
enum SupporterPlan: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Lifetime = 'lifetime';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly',
            self::Yearly => 'Yearly',
            self::Lifetime => 'Lifetime',
        };
    }

    public function amount(): int
    {
        return (int) config("supporters.prices.{$this->value}");
    }

    /**
     * The price to show, with any discount taken off.
     */
    public function price(float $percentOff = 0): string
    {
        return Number::currency(round($this->amount() * (1 - $percentOff / 100)) / 100, strtoupper(config('cashier.currency')), config('cashier.currency_locale'));
    }

    public function billing(): string
    {
        return match ($this) {
            self::Monthly => 'a month',
            self::Yearly => 'a year',
            self::Lifetime => 'once',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Monthly => 'The starter kit straight away, then another reward for most months you support. Cancel whenever you like.',
            self::Yearly => 'The starter kit and every monthly reward straight away, plus each season’s outfit as it arrives.',
            self::Lifetime => 'Everything supporters get, now and in future, plus two pieces only lifetime supporters have. One payment, nothing more to pay.',
        };
    }

    /**
     * How many months of support one payment counts for. A lifetime payment opens the whole reward track.
     */
    public function months(): int
    {
        return $this === self::Monthly ? 1 : 12;
    }

    /**
     * Stripe's name for how often the plan renews, or null for a single payment.
     */
    public function interval(): ?string
    {
        return match ($this) {
            self::Monthly => 'month',
            self::Yearly => 'year',
            self::Lifetime => null,
        };
    }
}
