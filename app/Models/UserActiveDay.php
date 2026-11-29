<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day (Europe/London) on which a survivor used the game, for retention in the daily stats.
 */
class UserActiveDay extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'active_on',
    ];

    protected function casts(): array
    {
        return [
            'active_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
