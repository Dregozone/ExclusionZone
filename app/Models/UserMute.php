<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMute extends Model
{
    protected $fillable = [
        'moderator_user_id',
        'target_user_id',
        'reason',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_user_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /**
     * When the mute ends, as the survivor reads it: just the time today, or the date and time later on.
     */
    public function endsAtLabel(): string
    {
        return $this->ends_at->format($this->ends_at->isToday() ? 'H:i' : 'd M, H:i');
    }
}
