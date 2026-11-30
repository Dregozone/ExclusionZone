<?php

namespace App\Models;

use Database\Factories\DailyContractFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of a survivor's three contracts for a day: work cycles, bazaar sales or travel legs to finish for a reward.
 */
class DailyContract extends Model
{
    /** @use HasFactory<DailyContractFactory> */
    use HasFactory;

    public const KIND_CYCLES = 'cycles';

    public const KIND_BAZAAR_SCRIP = 'bazaar_scrip';

    public const KIND_TRAVEL_LEGS = 'travel_legs';

    protected $fillable = [
        'user_id',
        'contract_date',
        'difficulty',
        'kind',
        'city_action_id',
        'skill_key',
        'target',
        'progress',
        'reward_scrip',
        'reward_xp',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'contract_date' => 'date',
            'target' => 'integer',
            'progress' => 'integer',
            'reward_scrip' => 'integer',
            'reward_xp' => 'integer',
            'completed_at' => 'datetime',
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

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'skill_key', 'key');
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * What to do, in a line, such as "Finish 10 cycles of Harbour fishing".
     */
    public function objective(): string
    {
        return match ($this->kind) {
            self::KIND_CYCLES => "Finish {$this->target} cycles of ".($this->cityAction?->label ?? 'a removed action').' in '.($this->cityAction?->city?->city ?? 'its city'),
            self::KIND_BAZAAR_SCRIP => "Sell {$this->target} scrip of goods at any bazaar",
            self::KIND_TRAVEL_LEGS => "Travel {$this->target} legs",
            default => 'Unknown contract',
        };
    }

    public function progressPercent(): int
    {
        return (int) min(100, floor($this->progress / max(1, $this->target) * 100));
    }
}
