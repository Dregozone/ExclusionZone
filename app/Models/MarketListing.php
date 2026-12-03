<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stack a survivor put up for sale at a trade post. The goods sit in escrow until the listing is
 * bought, cancelled or expires.
 */
class MarketListing extends Model
{
    public const ACTIVE = 'active';

    public const SOLD = 'sold';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'seller_id',
        'item_id',
        'quantity',
        'price',
        'city_id',
        'continent',
        'status',
        'expires_at',
        'buyer_id',
        'sold_at',
        'delivery_fee',
        'deliver_at',
        'delivered_at',
        'proceeds_collected_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price' => 'integer',
            'delivery_fee' => 'integer',
            'expires_at' => 'datetime',
            'sold_at' => 'datetime',
            'deliver_at' => 'datetime',
            'delivered_at' => 'datetime',
            'proceeds_collected_at' => 'datetime',
        ];
    }

    /**
     * Listings that can still be bought.
     *
     * @param  Builder<MarketListing>  $query
     */
    public function scopeForSale(Builder $query): void
    {
        $query->where('status', self::ACTIVE)->where('expires_at', '>', now());
    }

    public function unitPrice(): float
    {
        return $this->price / max(1, $this->quantity);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class)->withTrashed();
    }
}
