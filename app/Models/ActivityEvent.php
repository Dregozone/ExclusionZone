<?php

namespace App\Models;

use App\ActivityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One logged game event (a loop started, a cycle paid, a travel leg, a death, a bazaar sale) for the daily stats.
 */
class ActivityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'type',
        'city_action_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'quantity' => 'integer',
        ];
    }

    public static function record(User $user, ActivityType $type, ?int $cityActionId = null, int $quantity = 1): self
    {
        return self::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'city_action_id' => $cityActionId,
            'quantity' => $quantity,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cityAction(): BelongsTo
    {
        return $this->belongsTo(CityAction::class)->withTrashed();
    }
}
