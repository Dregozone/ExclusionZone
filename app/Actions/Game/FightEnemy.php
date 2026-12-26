<?php

namespace App\Actions\Game;

use App\FightOdds;
use App\FightOutcome;
use App\HarmCause;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Lottery;

/**
 * Fights run on the work loop, one round per cycle. Each side's blow lands on a roll against its hit
 * chance: the survivor's rises with combat skill and falls with the enemy's defence, and the enemy's
 * is its accuracy, lowered by the survivor's skill and best worn armour. A landed blow hits for a
 * roll up to the striker's maximum, the survivor's raised by skill and the best weapon they hold.
 * Nothing a survivor can buy changes the odds.
 */
class FightEnemy
{
    public function __construct(
        public PerformCityAction $performCityAction,
        public TrackSurvivalNeeds $trackSurvivalNeeds,
    ) {}

    /**
     * A random enemy waiting in the action's city that tests the action's skill, or null when the action
     * is not a fight. Only enemies up to the action's minimum level, and no more than Enemy::LEVEL_BAND
     * below it, turn up, so beginners never meet late-game enemies and veterans aren't stuck with easy ones.
     */
    public function chooseEnemy(CityAction $action): ?Enemy
    {
        if (! in_array($action->skill_key, Enemy::COMBAT_SKILLS, true)) {
            return null;
        }

        return Enemy::query()
            ->ordinary()
            ->where('city_id', $action->city_id)
            ->where('skill_key', $action->skill_key)
            ->whereBetween('level', [max(1, $action->min_level - Enemy::LEVEL_BAND), max(1, $action->min_level)])
            ->inRandomOrder()
            ->first();
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(User $user): void
    {
        if (! $user->canPerformTask('combat_initiate')) {
            throw new AuthorizationException('You are not allowed to start fights.');
        }

        if ($user->health <= $this->fleeAtHealth()) {
            throw new AuthorizationException('You are too hurt to fight. Eat something and heal up first.');
        }
    }

    /**
     * Fight one round with the work loop's enemy. Winning grants the enemy's XP and loot, which is the whole
     * reward for the fight, and lines up the next enemy. Returns null when no enemy is left to fight, so the
     * cycle pays out as ordinary work.
     *
     * @return array{outcome: FightOutcome, summary: string, xp: int}|null
     *
     * @throws AuthorizationException
     */
    public function round(User $user, UserWork $work): ?array
    {
        if ($work->boss_contract_id !== null) {
            return app(FightBossContract::class)->round($user, $work);
        }

        $enemy = $work->enemy ?? $this->engage($work, $this->chooseEnemy($work->cityAction));

        if ($enemy === null) {
            return null;
        }

        $skillProgress = $this->performCityAction->authorize($user, $work->cityAction);
        ['damage' => $damageDealt, 'text' => $strike] = $this->survivorStrike($user, $skillProgress->level, $enemy);
        $enemyHealth = max(0, ($work->enemy_health ?? $enemy->health) - $damageDealt);

        if ($enemyHealth === 0) {
            $levelsGained = $this->performCityAction->applyExperience($skillProgress, $enemy->xp_reward);
            $user->load('skills.skill');
            $spoils = collect(["+{$enemy->xp_reward} XP", ...$this->grantLoot($user, $enemy)]);
            app(AwardAchievement::class)->check($user, 'enemy_killed', ['enemy_key' => $enemy->key]);

            if ($levelsGained > 0) {
                $spoils->push("{$levelsGained} level gained");
            }

            $this->engage($work, $this->chooseEnemy($work->cityAction));

            return [
                'outcome' => FightOutcome::Won,
                'summary' => "You brought down the {$enemy->name}: {$strike} ({$spoils->implode(', ')}).",
                'xp' => $enemy->xp_reward,
            ];
        }

        $work->enemy_health = $enemyHealth;
        ['damage' => $damageTaken, 'text' => $retort] = $this->enemyStrike($user, $skillProgress->level, $enemy);

        if ($this->trackSurvivalNeeds->harm($user, $damageTaken, HarmCause::Combat)) {
            return [
                'outcome' => FightOutcome::Died,
                'summary' => "The {$enemy->name} struck you down.",
                'xp' => 0,
            ];
        }

        if ($user->health <= $this->fleeAtHealth()) {
            return [
                'outcome' => FightOutcome::Fled,
                'summary' => "Fighting the {$enemy->name}: {$strike}, {$retort}, and you fled with {$user->health} health left. No reward for that fight.",
                'xp' => 0,
            ];
        }

        return [
            'outcome' => FightOutcome::Ongoing,
            'summary' => "Fighting the {$enemy->name}: {$strike}, {$retort}. It has {$enemyHealth}/{$enemy->health} health left.",
            'xp' => 0,
        ];
    }

    /**
     * The survivor swings at the enemy: whether the blow lands, how hard, and how to say so.
     *
     * @return array{damage: int, text: string}
     */
    public function survivorStrike(User $user, int $skillLevel, Enemy $enemy): array
    {
        $weapon = $user->heldWeapon();
        $damage = $this->lands($this->survivorHitChancePercent($skillLevel, $enemy))
            ? $this->survivorDamage($user, $skillLevel, $weapon)
            : 0;

        return [
            'damage' => $damage,
            'text' => match (true) {
                $damage === 0 => 'you missed',
                $weapon === null => "you hit for {$damage}",
                default => "you hit for {$damage} with your {$weapon->name}",
            },
        ];
    }

    /**
     * The enemy strikes back: whether its blow lands and how much of it gets through.
     *
     * @return array{damage: int, text: string}
     */
    public function enemyStrike(User $user, int $skillLevel, Enemy $enemy): array
    {
        $damage = $this->lands($this->enemyHitChancePercent($enemy, $skillLevel, $user->wornArmour()))
            ? $this->enemyDamage($enemy, $skillLevel)
            : 0;

        return ['damage' => $damage, 'text' => $damage === 0 ? 'it missed you' : "it hit you for {$damage}"];
    }

    /**
     * How a fight with the enemy is likely to go for the survivor as they are now: each side's chance to
     * land a blow, the enemy's biggest hit, and how many rounds and how much health the fight should take
     * from the average blow each side lands.
     *
     * @return array{survivor_hit_chance_percent: int, enemy_hit_chance_percent: int, enemy_max_hit: int, expected_rounds: int, expected_health_lost: int, odds: FightOdds}
     */
    public function odds(User $user, Enemy $enemy): array
    {
        $skillLevel = $user->skillFor($enemy->skill_key)?->level ?? 1;
        $weapon = $user->heldWeapon();
        $survivorHitChance = $this->survivorHitChancePercent($skillLevel, $enemy);
        $enemyHitChance = $this->enemyHitChancePercent($enemy, $skillLevel, $user->wornArmour());
        $enemyMaxHit = max($enemy->min_damage, $enemy->max_damage);

        $averageBaseRoll = ((int) config('combat.survivor.base_damage_min') + (int) config('combat.survivor.base_damage_max')) / 2;
        $averageDamageDealt = max(1, $this->survivorBlow($user, $averageBaseRoll, $skillLevel, $weapon)) * $survivorHitChance / 100;
        $averageDamageTaken = $this->blowAfterBlocking(($enemy->min_damage + $enemyMaxHit) / 2, $skillLevel) * $enemyHitChance / 100;

        $expectedRounds = (int) ceil($enemy->health / max(0.01, $averageDamageDealt));
        $expectedHealthLost = (int) round($averageDamageTaken * ($expectedRounds - 1));
        $healthToSpare = max(1, $user->health - $this->fleeAtHealth());

        return [
            'survivor_hit_chance_percent' => $survivorHitChance,
            'enemy_hit_chance_percent' => $enemyHitChance,
            'enemy_max_hit' => $enemyMaxHit,
            'expected_rounds' => $expectedRounds,
            'expected_health_lost' => $expectedHealthLost,
            'odds' => FightOdds::forHealthCostPercent($expectedHealthLost / $healthToSpare * 100),
        ];
    }

    /**
     * One survivor's swing at another in a duel, by the same rules as fights against enemies: the target's
     * skill and armour make blows miss, and their skill turns part of a landed one aside. Returns the damage.
     */
    public function duelStrike(User $striker, int $strikerHealth, User $target): int
    {
        if (! $this->lands($this->duelHitChancePercent($striker, $target))) {
            return 0;
        }

        $baseRoll = random_int((int) config('combat.survivor.base_damage_min'), (int) config('combat.survivor.base_damage_max'));
        $blow = $this->blow($baseRoll, $striker->bestCombatLevel(), $striker->heldWeapon(), $strikerHealth / max(1, (int) config('duels.health')));

        return max(1, (int) round($this->blowAfterBlocking($blow, $target->bestCombatLevel())));
    }

    /**
     * What a swing in a duel deals on average, misses included, with the striker at full strength.
     */
    public function averageDuelDamage(User $striker, User $target): float
    {
        $averageBaseRoll = ((int) config('combat.survivor.base_damage_min') + (int) config('combat.survivor.base_damage_max')) / 2;
        $blow = $this->blow($averageBaseRoll, $striker->bestCombatLevel(), $striker->heldWeapon(), 1);

        return max(1, $this->blowAfterBlocking($blow, $target->bestCombatLevel())) * $this->duelHitChancePercent($striker, $target) / 100;
    }

    private function duelHitChancePercent(User $striker, User $target): int
    {
        return $this->withinHitChanceLimits(
            (int) config('combat.survivor.base_hit_chance_percent')
            + $striker->bestCombatLevel() * (int) config('combat.survivor.hit_chance_percent_per_skill_level')
            - $target->bestCombatLevel() * (int) config('combat.survivor.evasion_percent_per_skill_level')
            - ($target->wornArmour()?->defence_bonus ?? 0),
        );
    }

    /**
     * Point the work loop at a fresh enemy at full health, or at none.
     */
    private function engage(UserWork $work, ?Enemy $enemy): ?Enemy
    {
        $work->enemy()->associate($enemy);
        $work->enemy_health = $enemy?->health;

        return $enemy;
    }

    /**
     * The survivor's chance to land a blow: the base chance plus skill, less the enemy's defence.
     */
    private function survivorHitChancePercent(int $skillLevel, Enemy $enemy): int
    {
        return $this->withinHitChanceLimits(
            (int) config('combat.survivor.base_hit_chance_percent')
            + $skillLevel * (int) config('combat.survivor.hit_chance_percent_per_skill_level')
            - $enemy->defence,
        );
    }

    /**
     * The enemy's chance to land a blow: its accuracy, less the survivor's skill and armour.
     */
    private function enemyHitChancePercent(Enemy $enemy, int $skillLevel, ?Item $armour): int
    {
        return $this->withinHitChanceLimits(
            $enemy->accuracy
            - $skillLevel * (int) config('combat.survivor.evasion_percent_per_skill_level')
            - ($armour?->defence_bonus ?? 0),
        );
    }

    private function withinHitChanceLimits(int $percent): int
    {
        return max((int) config('combat.hit_chance.minimum_percent'), min((int) config('combat.hit_chance.maximum_percent'), $percent));
    }

    private function lands(int $hitChancePercent): bool
    {
        return random_int(1, 100) <= $hitChancePercent;
    }

    /**
     * A base roll plus skill and weapon, landing softer the more hurt the survivor is.
     */
    private function survivorDamage(User $user, int $skillLevel, ?Item $weapon): int
    {
        $baseRoll = random_int((int) config('combat.survivor.base_damage_min'), (int) config('combat.survivor.base_damage_max'));

        return max(1, (int) round($this->survivorBlow($user, $baseRoll, $skillLevel, $weapon)));
    }

    private function survivorBlow(User $user, float $baseRoll, int $skillLevel, ?Item $weapon): float
    {
        return $this->blow($baseRoll, $skillLevel, $weapon, $user->health / max(1, (int) config('survival.maximum')));
    }

    /**
     * A base roll plus skill and weapon, at half strength with no health left and full strength at full health.
     */
    private function blow(float $baseRoll, int $skillLevel, ?Item $weapon, float $healthShare): float
    {
        $roll = $baseRoll
            + $skillLevel * (int) config('combat.survivor.damage_per_skill_level')
            + ($weapon?->attack_bonus ?? 0);

        return $roll * (50 + 50 * $healthShare) / 100;
    }

    private function enemyDamage(Enemy $enemy, int $skillLevel): int
    {
        return (int) round($this->blowAfterBlocking(random_int($enemy->min_damage, max($enemy->min_damage, $enemy->max_damage)), $skillLevel));
    }

    /**
     * What is left of an enemy blow once the survivor's skill has turned part of it aside.
     */
    private function blowAfterBlocking(float $damage, int $skillLevel): float
    {
        $blockedPercent = min(
            (int) config('combat.survivor.maximum_blocked_percent'),
            $skillLevel * (int) config('combat.survivor.blocked_percent_per_skill_level'),
        );

        return $damage * (100 - $blockedPercent) / 100;
    }

    /**
     * Roll each entry of the enemy's loot table and put what drops in the survivor's pack.
     *
     * @return list<string>
     */
    private function grantLoot(User $user, Enemy $enemy): array
    {
        $drops = collect($enemy->lootTable())
            ->filter(fn (array $entry): bool => Lottery::odds((int) $entry['chance_percent'], 100)->choose());

        if ($drops->isEmpty()) {
            return [];
        }

        $itemsByKey = Item::query()->whereIn('key', $drops->pluck('item_key'))->get()->keyBy('key');

        return $drops
            ->filter(fn (array $entry): bool => $itemsByKey->has($entry['item_key']))
            ->map(function (array $entry) use ($user, $itemsByKey): string {
                $item = $itemsByKey[$entry['item_key']];
                $quantity = max(1, (int) $entry['quantity']);

                $user->inventoryItems()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0])->increment('quantity', $quantity);

                return "+{$quantity} {$item->name}";
            })
            ->values()
            ->all();
    }

    public function fleeAtHealth(): int
    {
        return (int) config('combat.flee_at_health');
    }
}
