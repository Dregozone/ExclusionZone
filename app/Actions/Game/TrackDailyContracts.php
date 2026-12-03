<?php

namespace App\Actions\Game;

use App\Models\CityAction;
use App\Models\DailyContract;
use App\Models\User;
use App\ScripSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Daily contracts: three a day per survivor, handed out the first time they open the city menu that day, only from
 * content the survivor can reach. Progress comes from the game's own hooks (work cycles, bazaar sales,
 * travel legs); a finished contract pays its scrip and skill XP once, and finishing all three extends the
 * survivor's streak.
 */
class TrackDailyContracts
{
    public function __construct(public PerformCityAction $performCityAction) {}

    /**
     * Today's contracts, made now if the survivor doesn't have them yet.
     *
     * @return Collection<int, DailyContract>
     */
    public function forToday(User $user): Collection
    {
        $today = $this->today();
        $contracts = $this->contractsOn($user, $today);

        if ($contracts->isNotEmpty() || ! $user->canPerformTask('city_action_perform')) {
            return $contracts;
        }

        DB::transaction(function () use ($user, $today): void {
            foreach ($this->draw($user) as $attributes) {
                DailyContract::query()->firstOrCreate(
                    ['user_id' => $user->id, 'contract_date' => $today, 'difficulty' => $attributes['difficulty']],
                    $attributes,
                );
            }
        });

        return $this->contractsOn($user, $today);
    }

    /**
     * The survivor's streak as it stands today: days in a row they finished all three, kept while today or
     * yesterday was the last such day.
     */
    public function streakFor(User $user): int
    {
        $lastDay = $user->contract_streak_date?->toDateString();

        return in_array($lastDay, [$this->today(), $this->yesterday()], true) ? (int) $user->contract_streak : 0;
    }

    /**
     * A work cycle of $action was paid.
     *
     * @return list<string> A line for each contract this finished.
     */
    public function recordCycle(User $user, CityAction $action): array
    {
        return $this->advance($user, fn (DailyContract $contract): bool => $contract->kind === DailyContract::KIND_CYCLES
            && $contract->city_action_id === $action->id, 1);
    }

    /**
     * Goods worth $scrip were sold at a bazaar.
     *
     * @return list<string>
     */
    public function recordBazaarSale(User $user, int $scrip): array
    {
        return $this->advance($user, fn (DailyContract $contract): bool => $contract->kind === DailyContract::KIND_BAZAAR_SCRIP, $scrip);
    }

    /**
     * The survivor arrived at the end of a travel leg.
     *
     * @return list<string>
     */
    public function recordTravelLeg(User $user): array
    {
        return $this->advance($user, fn (DailyContract $contract): bool => $contract->kind === DailyContract::KIND_TRAVEL_LEGS, 1);
    }

    /**
     * @param  callable(DailyContract): bool  $matches
     * @return list<string>
     */
    private function advance(User $user, callable $matches, int $amount): array
    {
        $finished = [];

        // Contracts are handed out when the survivor opens the city menu; until then there's nothing to advance.
        foreach ($this->contractsOn($user, $this->today())->reject->isComplete()->filter($matches) as $contract) {
            $line = DB::transaction(function () use ($user, $contract, $amount): ?string {
                $contract = DailyContract::query()->lockForUpdate()->find($contract->id);

                if ($contract === null || $contract->isComplete()) {
                    return null;
                }

                $contract->progress = min($contract->target, $contract->progress + $amount);

                if ($contract->progress < $contract->target) {
                    $contract->save();

                    return null;
                }

                $contract->completed_at = now();
                $contract->save();

                return $this->payOut($user, $contract);
            });

            if ($line !== null) {
                $finished[] = $line;
            }
        }

        return $finished;
    }

    private function payOut(User $user, DailyContract $contract): string
    {
        app(RecordScripChange::class)($user, (int) $contract->reward_scrip, ScripSource::ContractReward);

        if ($contract->skill_key !== null) {
            $skillProgress = $user->skillFor($contract->skill_key) ?? $this->performCityAction->createSkillProgress($user, $contract->skill_key);
            $skillProgress->gainExperience($contract->reward_xp);
        }

        $line = "Contract done: {$contract->objective()} (+{$contract->reward_scrip} scrip, +{$contract->reward_xp} ".($contract->skill?->display_name ?? 'skill').' XP).';

        $allDone = DailyContract::query()
            ->whereBelongsTo($user)
            ->whereDate('contract_date', $this->today())
            ->whereNull('completed_at')
            ->doesntExist();

        if (! $allDone) {
            return $line;
        }

        $user->refresh();
        $streak = $user->contract_streak_date?->toDateString() === $this->yesterday() ? $user->contract_streak + 1 : 1;
        $bonus = (int) config('contracts.streak_bonus_scrip_per_day') * min($streak, (int) config('contracts.streak_cap_days'));

        $user->forceFill([
            'contract_streak' => $streak,
            'contract_streak_date' => $this->today(),
        ])->save();
        app(RecordScripChange::class)($user, $bonus, ScripSource::ContractStreak);

        return "{$line} All three done: day {$streak} of your streak, +{$bonus} bonus scrip.";
    }

    /**
     * The three contracts to offer: work in this city, a bazaar sale, and a journey.
     *
     * @return list<array<string, mixed>>
     */
    private function draw(User $user): array
    {
        $contracts = [];
        $action = $this->doableActionHere($user);

        if ($action !== null) {
            $contracts[] = [
                'difficulty' => 'easy',
                'kind' => DailyContract::KIND_CYCLES,
                'city_action_id' => $action->id,
                'skill_key' => $action->skill_key,
                'target' => (int) config('contracts.easy.cycles'),
                'reward_scrip' => (int) config('contracts.easy.reward_scrip'),
                'reward_xp' => (int) config('contracts.easy.reward_xp'),
            ];
        }

        if ($user->canPerformTask('trade_create')) {
            $contracts[] = [
                'difficulty' => 'medium',
                'kind' => DailyContract::KIND_BAZAAR_SCRIP,
                'skill_key' => 'barter',
                'target' => (int) config('contracts.medium.bazaar_scrip'),
                'reward_scrip' => (int) config('contracts.medium.reward_scrip'),
                'reward_xp' => (int) config('contracts.medium.reward_xp'),
            ];
        }

        $contracts[] = [
            'difficulty' => 'travel',
            'kind' => DailyContract::KIND_TRAVEL_LEGS,
            'skill_key' => config('contracts.travel.reward_skill'),
            'target' => (int) config('contracts.travel.legs'),
            'reward_scrip' => (int) config('contracts.travel.reward_scrip'),
            'reward_xp' => (int) config('contracts.travel.reward_xp'),
        ];

        return $contracts;
    }

    /**
     * A random action in the survivor's city they can start right now at their levels, without items to
     * spend or healing to need, so the contract never asks for something out of reach.
     */
    private function doableActionHere(User $user): ?CityAction
    {
        $user->loadMissing('location.city', 'skills.skill', 'equipment.item');

        return CityAction::query()
            ->where('city_id', $user->location?->city_id)
            ->get()
            ->filter(function (CityAction $action) use ($user): bool {
                if (($action->required_items ?? []) !== [] || data_get($action->reward_profile, 'health')) {
                    return false;
                }

                try {
                    $this->performCityAction->authorize($user, $action);
                } catch (AuthorizationException) {
                    return false;
                }

                return true;
            })
            ->shuffle()
            ->first();
    }

    /**
     * @return Collection<int, DailyContract>
     */
    private function contractsOn(User $user, string $date): Collection
    {
        return DailyContract::query()
            ->with('cityAction.city', 'skill')
            ->whereBelongsTo($user)
            ->whereDate('contract_date', $date)
            ->orderByRaw("case difficulty when 'easy' then 1 when 'medium' then 2 else 3 end")
            ->get();
    }

    private function today(): string
    {
        return now(config('contracts.timezone'))->toDateString();
    }

    private function yesterday(): string
    {
        return now(config('contracts.timezone'))->subDay()->toDateString();
    }
}
