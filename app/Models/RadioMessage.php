<?php

namespace App\Models;

use Database\Factories\RadioMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadioMessage extends Model
{
    /** @use HasFactory<RadioMessageFactory> */
    use HasFactory;

    public const MAX_LENGTH = 500;

    protected $fillable = [
        'user_id',
        'body',
        'is_announcement',
    ];

    protected function casts(): array
    {
        return [
            'is_announcement' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    /**
     * Messages a moderator hasn't hidden.
     *
     * @param  Builder<RadioMessage>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * The moderator who hid this message.
     */
    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
