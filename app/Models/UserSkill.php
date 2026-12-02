<?php

namespace App\Models;

use App\Actions\Game\AwardAchievement;
use App\Events\SkillTierReached;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSkill extends Model
{
    protected $fillable = [
        'user_id',
        'skill_id',
        'level',
        'xp',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /**
     * Add experience and level up for every full level it covers.
     *
     * @return int How many levels were gained.
     */
    public function gainExperience(int $xp): int
    {
        $startingLevel = (int) $this->level;
        $levelsGained = 0;
        $this->xp += $xp;

        if ($xp > 0) {
            SkillXpGain::query()->create(['user_id' => $this->user_id, 'skill_id' => $this->skill_id, 'xp' => $xp]);
        }

        while ($this->xp >= $this->xpForNextLevel()) {
            $this->xp -= $this->xpForNextLevel();
            $this->level++;
            $levelsGained++;
        }

        $this->save();

        foreach (config('progression.tiers') as $tierLevel => $tierName) {
            if ($startingLevel < $tierLevel && $this->level >= $tierLevel) {
                SkillTierReached::dispatch($this, $tierName);
            }
        }

        if ($levelsGained > 0 && $this->user !== null) {
            $awardAchievement = app(AwardAchievement::class);
            $awardAchievement->check($this->user, 'skill_level');
            $awardAchievement->check($this->user, 'total_level');
        }

        return $levelsGained;
    }

    /**
     * XP needed within a level to reach the next one, from the curve in config/progression.php.
     */
    public static function experienceForLevel(int $level): int
    {
        $level = max(1, $level);

        return max(1, (int) floor(config('progression.xp_base') * ($level ** config('progression.xp_exponent'))));
    }

    /**
     * Total XP earned from a fresh level 1 to reach the given level.
     */
    public static function totalExperienceForLevel(int $level): int
    {
        $total = 0;

        for ($earlierLevel = 1; $earlierLevel < $level; $earlierLevel++) {
            $total += self::experienceForLevel($earlierLevel);
        }

        return $total;
    }

    /**
     * The tier name a level belongs to: Novice below the first milestone.
     */
    public static function tierForLevel(int $level): string
    {
        $tier = 'Novice';

        foreach (config('progression.tiers') as $tierLevel => $tierName) {
            if ($level >= $tierLevel) {
                $tier = $tierName;
            }
        }

        return $tier;
    }

    /**
     * Total XP needed within the current level to reach the next one.
     */
    public function xpForNextLevel(): int
    {
        return self::experienceForLevel((int) $this->level);
    }

    /**
     * XP still to earn before the next level.
     */
    public function xpToNextLevel(): int
    {
        return max(0, $this->xpForNextLevel() - $this->xp);
    }

    /**
     * How far through the current level the skill is, from 0 to 100.
     */
    public function progressPercent(): int
    {
        return (int) min(100, floor($this->xp / max(1, $this->xpForNextLevel()) * 100));
    }
}
