<?php

namespace App\Models;

use App\Weather;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserWork extends Model
{
    /**
     * The skills with their own scene in public/images/work.
     *
     * @var list<string>
     */
    public const SKILL_SCENES = [
        'barter',
        'combat_melee',
        'combat_ranged',
        'construction',
        'cooking',
        'crafting',
        'engineering',
        'fishing',
        'hunting',
        'medicine',
        'scavenging',
        'stealth',
        'survival',
    ];

    protected $attributes = [
        'weather' => 'clear',
        'cycles_completed' => 0,
        'xp_earned' => 0,
        'is_retreat' => false,
    ];

    protected $fillable = [
        'user_id',
        'work_type',
        'city_action_id',
        'next_city_action_id',
        'origin_city_id',
        'destination_city_id',
        'queued_city_ids',
        'is_retreat',
        'offered_item_id',
        'offered_quantity',
        'skill_key',
        'duration_seconds',
        'weather',
        'available_at',
        'cycles_completed',
        'xp_earned',
        'last_cycle_summary',
        'enemy_id',
        'enemy_health',
        'boss_contract_id',
    ];

    protected function casts(): array
    {
        return [
            'available_at' => 'immutable_datetime',
            'queued_city_ids' => 'array',
            'is_retreat' => 'boolean',
            'offered_quantity' => 'integer',
            'cycles_completed' => 'integer',
            'xp_earned' => 'integer',
            'enemy_health' => 'integer',
            'weather' => Weather::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cityAction(): BelongsTo
    {
        return $this->belongsTo(CityAction::class)->withTrashed();
    }

    /**
     * The city action queued to start when this loop or route ends.
     */
    public function nextCityAction(): BelongsTo
    {
        return $this->belongsTo(CityAction::class, 'next_city_action_id');
    }

    public function originCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'origin_city_id')->withTrashed();
    }

    public function destinationCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'destination_city_id')->withTrashed();
    }

    public function offeredItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'offered_item_id')->withTrashed();
    }

    /**
     * The boss contract a fight is part of, when the enemy is a boss whose health is shared.
     */
    public function bossContract(): BelongsTo
    {
        return $this->belongsTo(BossContract::class);
    }

    /**
     * The enemy a fight is against. An enemy deleted mid-fight is swapped for another one in the next round.
     */
    public function enemy(): BelongsTo
    {
        return $this->belongsTo(Enemy::class);
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'skill_key', 'key');
    }

    public function isCityAction(): bool
    {
        return $this->work_type === 'city_action';
    }

    public function isTravel(): bool
    {
        return $this->work_type === 'travel';
    }

    /**
     * The cities still to visit after this leg of a travel route, in order.
     *
     * @return list<int>
     */
    public function queuedCityIds(): array
    {
        return array_values(array_map('intval', $this->queued_city_ids ?? []));
    }

    public function isBrainScorcher(): bool
    {
        return $this->work_type === 'brain_scorcher';
    }

    public function isLesson(): bool
    {
        return $this->work_type === 'lesson';
    }

    /**
     * The public path of the scene shown while this work runs. Skills added through the admin screens use the default scene.
     */
    public function sceneImagePath(): string
    {
        $scene = match (true) {
            $this->isTravel() => 'travel',
            $this->isBrainScorcher() => 'brain_scorcher',
            in_array($this->skill_key, self::SKILL_SCENES, true) => $this->skill_key,
            default => 'default',
        };

        return "images/work/{$scene}.jpg";
    }
}
