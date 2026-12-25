<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A complete look a supporter saved, to put on again in one go.
 */
class CosmeticPreset extends Model
{
    protected $fillable = [
        'user_id',
        'slot',
        ...PremiumCosmetic::LOADOUT_COLUMNS,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
