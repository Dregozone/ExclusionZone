<?php

namespace App\Models;

use App\DuelStatus;
use Database\Factories\DuelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A duel request between two survivors and, once accepted, how the fight went.
 */
class Duel extends Model
{
    /** @use HasFactory<DuelFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $fillable = [
        'challenger_id',
        'opponent_id',
        'city_id',
        'status',
        'winner_id',
        'is_rated',
        'challenger_health',
        'opponent_health',
        'challenger_rating_change',
        'opponent_rating_change',
        'rounds',
        'expires_at',
        'fought_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DuelStatus::class,
            'is_rated' => 'boolean',
            'rounds' => 'array',
            'expires_at' => 'immutable_datetime',
            'fought_at' => 'immutable_datetime',
        ];
    }

    public function challenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'challenger_id');
    }

    public function opponent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opponent_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class)->withTrashed();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('challenger_id', $user->id)
            ->orWhere('opponent_id', $user->id));
    }

    /**
     * Duels between two survivors, whoever challenged.
     *
     * @param  Builder<self>  $query
     */
    public function scopeBetween(Builder $query, User $one, User $other): void
    {
        $query->whereIn('challenger_id', [$one->id, $other->id])->whereIn('opponent_id', [$one->id, $other->id]);
    }

    /**
     * Requests still waiting for an answer.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingAnswer(Builder $query): void
    {
        $query->where('status', DuelStatus::Pending)->where('expires_at', '>', now());
    }

    public function isAwaitingAnswer(): bool
    {
        return $this->status === DuelStatus::Pending && $this->expires_at->isFuture();
    }

    public function isChallenger(User $user): bool
    {
        return $this->challenger_id === $user->id;
    }

    public function otherSide(User $user): User
    {
        return $this->isChallenger($user) ? $this->opponent : $this->challenger;
    }

    public function ratingChangeFor(User $user): int
    {
        return $this->isChallenger($user) ? $this->challenger_rating_change : $this->opponent_rating_change;
    }

    /**
     * How a fought duel ended for one of its survivors.
     *
     * @return 'won'|'lost'|'drew'
     */
    public function resultFor(User $user): string
    {
        return match (true) {
            $this->winner_id === $user->id => 'won',
            $this->challenger_health === $this->opponent_health => 'drew',
            default => 'lost',
        };
    }
}
