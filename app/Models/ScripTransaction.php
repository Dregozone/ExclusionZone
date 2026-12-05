<?php

namespace App\Models;

use App\ScripSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scrip change in the economy ledger: positive when scrip reached a survivor, negative when it left them.
 */
class ScripTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'amount',
        'source',
        'item_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'source' => ScripSource::class,
            'quantity' => 'integer',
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
