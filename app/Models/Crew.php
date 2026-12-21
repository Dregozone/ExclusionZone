<?php

namespace App\Models;

use Database\Factories\CrewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A crew: up to config('crews.max_members') survivors with a tag beside their names, a leader who manages
 * membership, a private radio channel and a shared stash kept at trade posts.
 */
class Crew extends Model
{
    /** @use HasFactory<CrewFactory> */
    use HasFactory;

    public const TAG_PATTERN = '/^[A-Z0-9]{2,5}$/';

    protected $fillable = [
        'name',
        'tag',
        'leader_id',
        'withdrawal_limit_per_day',
    ];

    protected function casts(): array
    {
        return [
            'withdrawal_limit_per_day' => 'integer',
        ];
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CrewMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'crew_members')->withTimestamps();
    }

    public function invites(): HasMany
    {
        return $this->hasMany(CrewInvite::class);
    }

    public function stashItems(): HasMany
    {
        return $this->hasMany(CrewStashItem::class);
    }

    public function stashLogs(): HasMany
    {
        return $this->hasMany(CrewStashLog::class);
    }

    public function radioMessages(): HasMany
    {
        return $this->hasMany(RadioMessage::class);
    }

    public function isLedBy(User $user): bool
    {
        return (int) $this->leader_id === $user->id;
    }

    public function hasMember(User $user): bool
    {
        return $this->memberships()->where('user_id', $user->id)->exists();
    }

    public function isFull(): bool
    {
        return $this->memberships()->count() >= (int) config('crews.max_members');
    }
}
