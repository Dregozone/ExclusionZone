<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One deposit into or withdrawal from a crew stash: who moved what, and how many.
 */
class CrewStashLog extends Model
{
    public const DEPOSIT = 'deposit';

    public const WITHDRAW = 'withdraw';

    protected $fillable = [
        'crew_id',
        'user_id',
        'item_id',
        'quantity',
        'direction',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
