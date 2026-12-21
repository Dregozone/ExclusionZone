<?php

namespace App\Actions\Game;

use App\FightOutcome;
use App\HarmCause;
use App\Models\BossContract;
use App\Models\BossContractContribution;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Lottery;
use InvalidArgumentException;

/**
 * Combat contracts: a boss loose in a city for a limited time. Survivors join by starting a fight
 * against it, and every round they fight wears down one health pool they all share. When it falls,
 * everyone who hurt it is paid once: XP and the boss's loot split by the share of the damage each
 * did, plus a roll each on its rare-drop table.
 */
class FightBossContract
{
    public function __construct(
        public FightEnemy $fightEnemy,
        public PerformCityAction $performCityAction,
        public TrackSurvivalNeeds $trackSurvivalNeeds,
        public AnnounceOnRadio $announceOnRadio,
    ) {}

    /**
     * Put a boss in its city with full health until the contract runs out, and say so on channel 7.
     */
    public function open(Enemy $boss, ?int $durationHours = null, ?User $startedBy = null): BossContract
    {
        if (! $boss->is_boss) {
            throw new InvalidArgumentException("{$boss->name} is not a boss.");
        }

        if (BossContract::query()->activeAt()->where('enemy_id', $boss->id)->exists()) {
            throw new InvalidArgumentException("There is already an open contract on the {$boss->name}.");
        }

        $contract = BossContract::query()->create([
            'enemy_id' => $boss->id,
            'city_id' => $boss->city_id,
            'max_health' => $boss->health,
            'health' => $boss->health,
            'starts_at' => now(),
            'ends_at' => now()->addHours(max(1, $durationHours ?? (int) config('boss_contracts.duration_hours'))),
            'started_by' => $startedBy?->id,
        ]);

        $contract->load('city');

        ($this->announceOnRadio)("Combat contract: a {$boss->name} has been sighted in {$contract->city->city}. Everyone who hurts it shares the spoils. Open until ".$contract->ends_at->format('D H:i').'.');

        return $contract;
    }

    /**
     * Open a contract on one boss whose city has none, unless enough are already open.
     */
    public function openScheduled(): ?BossContract
    {
        if (BossContract::query()->activeAt()->count() >= (int) config('boss_contracts.max_active')) {
            return null;
        }

        $busyCityIds = BossContract::query()->activeAt()->pluck('city_id');

        $boss = Enemy::query()
            ->where('is_boss', true)
            ->whereNotIn('city_id', $busyCityIds)
            ->whereHas('city')
            ->inRandomOrder()
            ->first();

        return $boss === null ? null : $this->open($boss);
    }

    /**
     * End an open contract early, with nobody paid.
     */
    public function close(BossContract $contract): void
    {
        if (! $contract->isActive()) {
            return;
        }

        $contract->update(['ends_at' => now()]);
        $this->closeExpired();
    }

    /**
     * Say on channel 7 that each contract which ran out with its boss still standing has closed.
     */
    public function closeExpired(): int
    {
        $expired = BossContract::query()
            ->with('enemy', 'city')
            ->whereNull('defeated_at')
            ->whereNull('closed_at')
            ->where('ends_at', '<=', now())
            ->get();

        foreach ($expired as $contract) {
            $contract->update(['closed_at' => now()]);
            ($this->announceOnRadio)("The contract on the {$contract->enemy->name} in {$contract->city->city} has closed. It slipped away with {$contract->health}/{$contract->max_health} health left.");
        }

        return $expired->count();
    }

    /**
     * The combat action a survivor fights the boss through: the easiest one in its city, using the
     * boss's skill, that the survivor can do now.
     *
     * @throws AuthorizationException
     */
    public function actionFor(User $user, BossContract $contract): CityAction
    {
        $actions = CityAction::query()
            ->where('city_id', $contract->city_id)
            ->where('skill_key', $contract->enemy->skill_key)
            ->orderBy('min_level')
            ->get();

        if ($actions->isEmpty()) {
            throw new AuthorizationException("Nobody here can fight the {$contract->enemy->name} yet.");
        }

        $firstDenial = null;

        foreach ($actions as $action) {
            try {
                $this->performCityAction->authorize($user, $action);

                return $action;
            } catch (AuthorizationException $exception) {
                $firstDenial ??= $exception;
            }
        }

        throw $firstDenial;
    }

    /**
     * Join the fight: start a work loop on the boss's combat action, aimed at the boss.
     *
     * @throws AuthorizationException
     */
    public function join(User $user, BossContract $contract): UserWork
    {
        $contract->loadMissing('enemy', 'city');

        if (! $contract->isActive()) {
            throw new AuthorizationException("The contract on the {$contract->enemy->name} is closed.");
        }

        if ($user->location?->city_id !== $contract->city_id) {
            throw new AuthorizationException("You have to be in {$contract->city->city} to fight the {$contract->enemy->name}.");
        }

        return app(StartUserWork::class)->forCityAction($user, $this->actionFor($user, $contract), $contract);
    }

    /**
     * Fight one round against the boss. The damage comes off the shared health and is added to the
     * survivor's tally. The round that brings it down pays out every survivor who hurt it.
     *
     * @return array{outcome: FightOutcome, summary: string, xp: int}
     *
     * @throws AuthorizationException
     */
    public function round(User $user, UserWork $work): array
    {
        $contract = BossContract::query()->with('enemy', 'city')->lockForUpdate()->find($work->boss_contract_id);

        if ($contract === null || $contract->isDefeated()) {
            throw new AuthorizationException('The boss is already down, so the contract is closed.');
        }

        $boss = $contract->enemy;

        if ($contract->hasExpired()) {
            throw new AuthorizationException("The contract on the {$boss->name} ran out before it fell.");
        }

        $skillProgress = $this->performCityAction->authorize($user, $work->cityAction);
        ['damage' => $rolledDamage, 'text' => $strike] = $this->fightEnemy->survivorStrike($user, $skillProgress->level, $boss);
        $damageDealt = min($rolledDamage, $contract->health);

        $contribution = BossContractContribution::query()->firstOrCreate(['boss_contract_id' => $contract->id, 'user_id' => $user->id]);
        $contribution->increment('damage', $damageDealt, ['rounds' => $contribution->rounds + 1]);

        $contract->health -= $damageDealt;
        $work->enemy_health = $contract->health;

        if ($contract->health === 0) {
            $contract->defeated_at = now();
            $contract->save();

            $payouts = $this->payOut($contract);
            $own = $payouts[$user->id] ?? ['xp' => 0, 'summary' => ''];

            ($this->announceOnRadio)($this->killBulletin($contract, $user));

            return [
                'outcome' => FightOutcome::Won,
                'summary' => "You landed the final blow on the {$boss->name}: {$strike}. Your share of the spoils: {$own['summary']}.",
                'xp' => $own['xp'],
            ];
        }

        $contract->save();

        ['damage' => $damageTaken, 'text' => $retort] = $this->fightEnemy->enemyStrike($user, $skillProgress->level, $boss);

        if ($this->trackSurvivalNeeds->harm($user, $damageTaken, HarmCause::Combat)) {
            return [
                'outcome' => FightOutcome::Died,
                'summary' => "The {$boss->name} struck you down. Your {$contribution->damage} damage still counts if it falls before the contract ends.",
                'xp' => 0,
            ];
        }

        if ($user->health <= $this->fightEnemy->fleeAtHealth()) {
            return [
                'outcome' => FightOutcome::Fled,
                'summary' => "Fighting the {$boss->name}: {$strike}, {$retort}, and you fled with {$user->health} health left. Your {$contribution->damage} damage still counts if it falls before the contract ends.",
                'xp' => 0,
            ];
        }

        return [
            'outcome' => FightOutcome::Ongoing,
            'summary' => "Fighting the {$boss->name}: {$strike}, {$retort}. It has {$contract->health}/{$contract->max_health} health left; you have dealt {$contribution->damage} in all.",
            'xp' => 0,
        ];
    }

    /**
     * Pay everyone who hurt a fallen boss, once. XP and the loot that drops are split by each
     * survivor's share of the damage, and every one of them rolls the rare-drop table.
     *
     * @return array<int, array{xp: int, summary: string}> keyed by user id
     */
    public function payOut(BossContract $contract): array
    {
        return DB::transaction(function () use ($contract): array {
            $contract = BossContract::query()->with('enemy')->lockForUpdate()->findOrFail($contract->id);

            if (! $contract->isDefeated() || $contract->rewarded_at !== null) {
                return [];
            }

            $boss = $contract->enemy;
            $contributions = $contract->contributions()
                ->with('user.skills.skill')
                ->where('damage', '>', 0)
                ->whereNull('rewarded_at')
                ->orderByDesc('damage')
                ->orderBy('id')
                ->get();
            $totalDamage = max(1, (int) $contributions->sum('damage'));
            $lootShares = $this->splitLoot($boss, $contributions, $totalDamage);
            $itemsByKey = Item::query()
                ->whereIn('key', [...array_column($boss->lootTable(), 'item_key'), ...array_column($boss->rareLootTable(), 'item_key')])
                ->get()
                ->keyBy('key');
            $payouts = [];

            foreach ($contributions as $contribution) {
                $user = $contribution->user;
                $xp = max(1, (int) round($boss->xp_reward * $contribution->damage / $totalDamage));
                $skillProgress = $user->skillFor($boss->skill_key) ?? $this->performCityAction->createSkillProgress($user, $boss->skill_key);
                $levelsGained = $this->performCityAction->applyExperience($skillProgress, $xp);
                $spoils = ["+{$xp} XP"];

                $drops = $lootShares[$contribution->id] ?? [];

                foreach ($boss->rareLootTable() as $entry) {
                    if (Lottery::odds((int) $entry['chance_percent'], 100)->choose()) {
                        $drops[$entry['item_key']] = ($drops[$entry['item_key']] ?? 0) + max(1, (int) $entry['quantity']);
                    }
                }

                foreach ($drops as $itemKey => $quantity) {
                    $item = $itemsByKey->get($itemKey);

                    if ($item === null || $quantity < 1) {
                        continue;
                    }

                    $user->inventoryItems()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0])->increment('quantity', $quantity);
                    $spoils[] = "+{$quantity} {$item->name}";
                }

                if ($levelsGained > 0) {
                    $spoils[] = "{$levelsGained} level gained";
                }

                $summary = implode(', ', $spoils);
                $contribution->update(['xp_awarded' => $xp, 'reward_summary' => $summary, 'rewarded_at' => now()]);
                app(AwardAchievement::class)->check($user, 'enemy_killed', ['enemy_key' => $boss->key]);

                $payouts[$user->id] = ['xp' => $xp, 'summary' => $summary];
            }

            $contract->update(['rewarded_at' => now()]);

            return $payouts;
        });
    }

    /**
     * The kill board for a city: the open contract there with its top contributors, and the last few kills.
     *
     * @return array{contract: ?BossContract, top: Collection<int, BossContractContribution>, own_damage: int, recent_kills: Collection<int, BossContract>}
     */
    public function boardFor(?City $city, User $user): array
    {
        if ($city === null) {
            return ['contract' => null, 'top' => new Collection, 'own_damage' => 0, 'recent_kills' => new Collection];
        }

        $contract = BossContract::query()->activeAt()->with('enemy')->whereBelongsTo($city)->latest('starts_at')->first();

        return [
            'contract' => $contract,
            'top' => $contract === null ? new Collection : $contract->contributions()
                ->with('user:id,name')
                ->where('damage', '>', 0)
                ->orderByDesc('damage')
                ->limit((int) config('boss_contracts.board_size'))
                ->get(),
            'own_damage' => $contract === null ? 0 : (int) $contract->contributions()->where('user_id', $user->id)->value('damage'),
            'recent_kills' => BossContract::query()
                ->with(['enemy', 'contributions' => fn ($query) => $query->with('user:id,name')->orderByDesc('damage')->limit(1)])
                ->whereBelongsTo($city)
                ->whereNotNull('defeated_at')
                ->latest('defeated_at')
                ->limit((int) config('boss_contracts.recent_kills_shown'))
                ->get(),
        ];
    }

    /**
     * Roll the boss's loot table once for the kill and split each drop between the survivors by their
     * share of the damage, rounding so the whole drop is handed out (largest remainders first).
     *
     * @param  Collection<int, BossContractContribution>  $contributions
     * @return array<int, array<string, int>> item quantities keyed by contribution id, then item key
     */
    private function splitLoot(Enemy $boss, Collection $contributions, int $totalDamage): array
    {
        $shares = [];

        foreach ($boss->lootTable() as $entry) {
            if (! Lottery::odds((int) $entry['chance_percent'], 100)->choose()) {
                continue;
            }

            $quantity = max(1, (int) $entry['quantity']);
            $exact = $contributions->mapWithKeys(fn (BossContractContribution $contribution): array => [$contribution->id => $quantity * $contribution->damage / $totalDamage]);
            $given = $exact->map(fn (float $amount): int => (int) floor($amount))->all();
            $leftOver = $quantity - array_sum($given);

            foreach ($exact->sortByDesc(fn (float $amount): float => $amount - floor($amount))->keys()->take($leftOver) as $contributionId) {
                $given[$contributionId]++;
            }

            foreach ($given as $contributionId => $amount) {
                if ($amount > 0) {
                    $shares[$contributionId][$entry['item_key']] = ($shares[$contributionId][$entry['item_key']] ?? 0) + $amount;
                }
            }
        }

        return $shares;
    }

    private function killBulletin(BossContract $contract, User $finisher): string
    {
        $top = $contract->contributions()->with('user:id,name')->orderByDesc('damage')->first();
        $fighters = $contract->contributions()->where('damage', '>', 0)->count();

        return "The {$contract->enemy->name} has fallen in {$contract->city->city}. {$finisher->name} landed the final blow"
            .($top !== null && $top->user_id !== $finisher->id ? "; {$top->user->name} did the most damage ({$top->damage})" : '')
            .". {$fighters} ".($fighters === 1 ? 'survivor shares' : 'survivors share').' the spoils.';
    }
}
