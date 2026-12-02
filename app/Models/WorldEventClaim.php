<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A survivor searched a supply drop, so they can't search it again.
 */
class WorldEventClaim extends Model
{
    protected $fillable = [
        'world_event_id',
        'user_id',
    ];

    public function worldEvent(): BelongsTo
    {
        return $this->belongsTo(WorldEvent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
