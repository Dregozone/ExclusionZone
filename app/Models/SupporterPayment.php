<?php

namespace App\Models;

use App\SupporterPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment towards the Zone, recorded when Stripe confirms it.
 */
class SupporterPayment extends Model
{
    protected $fillable = [
        'user_id',
        'plan',
        'stripe_reference',
        'stripe_payment_intent',
        'amount',
        'currency',
        'covers_until',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'plan' => SupporterPlan::class,
            'amount' => 'integer',
            'covers_until' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeKept(Builder $query): void
    {
        $query->whereNull('refunded_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
