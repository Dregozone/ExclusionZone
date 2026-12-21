<?php

namespace App\Models;

use Database\Factories\EnemyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something hostile waiting in a city. City actions there that use the same combat skill fight it.
 * Its accuracy is its chance to land a blow, its max damage is its biggest hit, and its defence lowers
 * the survivor's chance to land one.
 */
class Enemy extends Model
{
    /** @use HasFactory<EnemyFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The skills a fight can test.
     *
     * @var list<string>
     */
    public const COMBAT_SKILLS = ['combat_melee', 'combat_ranged'];

    /**
     * How far below a combat action's minimum level an enemy can be and still turn up in it, so tough
     * actions don't fill up with easy enemies.
     */
    public const LEVEL_BAND = 20;

    protected $fillable = [
        'city_id',
        'key',
        'name',
        'description',
        'skill_key',
        'level',
        'health',
        'min_damage',
        'max_damage',
        'accuracy',
        'defence',
        'xp_reward',
        'is_boss',
        'loot',
        'rare_loot',
    ];

    protected function casts(): array
    {
        return [
            'health' => 'integer',
            'min_damage' => 'integer',
            'max_damage' => 'integer',
            'accuracy' => 'integer',
            'defence' => 'integer',
            'xp_reward' => 'integer',
            'is_boss' => 'boolean',
            'loot' => 'array',
            'rare_loot' => 'array',
        ];
    }

    /**
     * Ordinary enemies, which turn up in everyday fights. Bosses only come with a contract.
     *
     * @param  Builder<Enemy>  $query
     */
    public function scopeOrdinary(Builder $query): void
    {
        $query->where('is_boss', false);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'skill_key', 'key');
    }

    /**
     * @return list<array{item_key: string, chance_percent: int, quantity: int}>
     */
    public function lootTable(): array
    {
        return array_values($this->loot ?? []);
    }

    /**
     * A boss's rare drops: every survivor who hurt it rolls each one when it falls.
     *
     * @return list<array{item_key: string, chance_percent: int, quantity: int}>
     */
    public function rareLootTable(): array
    {
        return array_values($this->rare_loot ?? []);
    }

    public function bossContracts(): HasMany
    {
        return $this->hasMany(BossContract::class);
    }
}
