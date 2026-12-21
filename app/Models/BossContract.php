<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\BossContractFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A boss loose in a city for a limited time. Every survivor fighting it wears down the same health
 * pool; when it falls, everyone who hurt it is paid once, split by how much damage they did.
 */
class BossContract extends Model
{
    /** @use HasFactory<BossContractFactory> */
    use HasFactory;

    protected $fillable = [
        'enemy_id',
        'city_id',
        'max_health',
        'health',
        'starts_at',
        'ends_at',
        'defeated_at',
        'rewarded_at',
        'closed_at',
        'started_by',
    ];

    protected function casts(): array
    {
        return [
            'max_health' => 'integer',
            'health' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'defeated_at' => 'datetime',
            'rewarded_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * Contracts still open to fight at the given moment, now by default.
     *
     * @param  Builder<BossContract>  $query
     */
    public function scopeActiveAt(Builder $query, ?CarbonInterface $moment = null): void
    {
        $moment ??= now();

        $query->whereNull('defeated_at')->where('starts_at', '<=', $moment)->where('ends_at', '>', $moment);
    }

    public function isActive(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return $this->defeated_at === null && $this->starts_at->lte($moment) && $this->ends_at->gt($moment);
    }

    public function isDefeated(): bool
    {
        return $this->defeated_at !== null;
    }

    /**
     * Ran out of time before anyone brought the boss down.
     */
    public function hasExpired(?CarbonInterface $moment = null): bool
    {
        return $this->defeated_at === null && $this->ends_at->lte($moment ?? now());
    }

    public function enemy(): BelongsTo
    {
        return $this->belongsTo(Enemy::class)->withTrashed();
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class)->withTrashed();
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(BossContractContribution::class);
    }
}
