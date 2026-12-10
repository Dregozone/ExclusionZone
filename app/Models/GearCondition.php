<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How worn a survivor's piece of gear is, from 100 (as new) to 0 (broken). Copies of the same item share it.
 */
class GearCondition extends Model
{
    protected $fillable = [
        'user_id',
        'item_id',
        'durability',
    ];

    protected function casts(): array
    {
        return [
            'durability' => 'integer',
        ];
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
