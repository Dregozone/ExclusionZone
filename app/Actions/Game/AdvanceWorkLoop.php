<?php

namespace App\Actions\Game;

use App\ActivityType;
use App\FightOutcome;
use App\Models\ActivityEvent;
use App\Models\CityAction;
use App\Models\Item;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AdvanceWorkLoop
{
    /**
     * How long a work loop may run before the player has to restart it.
     */
    public const MAX_LOOP_HOURS = 8;

    public function __construct(
        public PerformCityAction $performCityAction,
        public FightEnemy $fightEnemy,
        public CalculateWorkDuration $calculateWorkDuration,
        public RecordQuestActionProgress $recordQuestActionProgress,
        public TrackSurvivalNeeds $trackSurvivalNeeds,
    ) {}

    /**
     * Settle every cycle of the player's city action whose timer has run out, restarting
     * the timer after each one. A cycle that can't be followed by another ends the loop.
     *
     * @return array{cycles:int,last_status:?string,loop_ended:bool}
     */
    public function __invoke(User $user): array
    {
        $cycles = 0;
        $lastStatus = null;

        while (true) {
            $cycle = DB::transaction(fn (): ?array => $this->settleNextCycle($user));

            if ($cycle === null) {
                return ['cycles' => $cycles, 'last_status' => $lastStatus, 'loop_ended' => false];
            }

            $lastStatus = $cycle['status'];
            $cycles += $cycle['rewarded'] ? 1 : 0;

            if ($cycle['loop_ended']) {
                return ['cycles' => $cycles, 'last_status' => $lastStatus, 'loop_ended' => true];
            }
        }
    }

    /**
     * @return array{status:string,rewarded:bool,loop_ended:bool}|null
     */
    private function settleNextCycle(User $user): ?array
    {
        $work = UserWork::query()
            ->with('cityAction.skill')
            ->whereBelongsTo($user)
            ->where('work_type', 'city_action')
            ->where('available_at', '<=', now())
            ->lockForUpdate()
            ->first();

        if ($work === null) {
            return null;
        }

        // Another request may have settled a cycle since these relations were loaded.
        $user->load('location.city', 'skills.skill', 'equipment.item');

        try {
            $cycle = $this->rewardCycle($user, $work);
        } catch (AuthorizationException $exception) {
            return $this->endLoop($user, $work, $exception->getMessage(), $exception->getMessage(), false, startQueuedAction: true);
        }

        // Dying in a fight already stopped the work, so there is no loop left to end.
        if ($cycle['died'] ?? false) {
            return ['status' => $cycle['status'], 'rewarded' => false, 'loop_ended' => true];
        }

        // Fleeing a fight ends the loop without starting what was queued after it.
        if (! $cycle['rewarded']) {
            return $this->endLoop($user, $work, $cycle['status'], $cycle['status'], false, startQueuedAction: ! ($cycle['fled'] ?? false));
        }

        ActivityEvent::record($user, ActivityType::CyclePaid, $work->city_action_id, details: [
            'xp' => (int) $cycle['xp'],
            'scrip_value' => $this->bazaarValueOf($work->cityAction),
            'duration_seconds' => (int) $work->duration_seconds,
        ]);

        $brokenGear = app(MaintainGear::class)->wearAfterCycle($user);

        if ($brokenGear !== []) {
            $cycle['status'] .= ' Your '.implode(' and ', $brokenGear).' wore out and broke. Repair it at a trade post.';
        }

        $hazards = app(ExposeToHazards::class)->afterWorkCycle($user, $work);

        if ($hazards['died']) {
            return ['status' => 'You collapsed before you could finish. '.$cycle['status'], 'rewarded' => true, 'loop_ended' => true];
        }

        $cycle['status'] = trim("{$cycle['status']} {$hazards['injuries']}");

        $guideFirstDay = app(GuideFirstDay::class);
        $firstDayNotes = array_filter([$guideFirstDay->grantFirstWin($user, $work), $guideFirstDay->record($user, 'finish_cycle')]);

        if ($firstDayNotes !== []) {
            $cycle['status'] .= ' '.implode(' ', $firstDayNotes);
        }

        // A fight round that didn't end the fight pays nothing, so it isn't a finished cycle for contracts.
        if ($cycle['xp'] > 0 || $work->enemy_id === null) {
            $contractLines = app(TrackDailyContracts::class)->recordCycle($user, $work->cityAction);

            if ($contractLines !== []) {
                $cycle['status'] .= ' '.implode(' ', $contractLines);
            }
        }

        $work->cycles_completed++;
        $work->xp_earned += $cycle['xp'];
        $work->last_cycle_summary = $cycle['status'];

        if ($this->trackSurvivalNeeds->exert($user, $work->cityAction->hunger_cost, $work->cityAction->fatigue_cost)) {
            return ['status' => 'You collapsed before you could finish. '.$cycle['status'], 'rewarded' => true, 'loop_ended' => true];
        }

        $stopReason = $this->reasonLoopCannotContinue($user, $work);

        if ($stopReason !== null) {
            return $this->endLoop($user, $work, $cycle['status'], $stopReason, true, startQueuedAction: true);
        }

        $duration = $this->calculateWorkDuration->forCityAction($user, $work->cityAction);

        $work->fill([
            'duration_seconds' => $duration,
            'weather' => $this->calculateWorkDuration->currentWeather($user),
            'available_at' => $work->available_at->addSeconds($duration),
        ])->save();

        return ['status' => $cycle['status'], 'rewarded' => true, 'loop_ended' => false];
    }

    /**
     * A fight pays out only for the round that brings its enemy down, with the enemy's XP and loot; earlier rounds just trade blows.
     *
     * @return array{status:string,rewarded:bool,xp:int,died?:bool,fled?:bool}
     *
     * @throws AuthorizationException
     */
    private function rewardCycle(User $user, UserWork $work): array
    {
        $action = $work->cityAction;

        if ($action === null) {
            throw new AuthorizationException('That action is no longer available.');
        }

        $missingItems = $this->performCityAction->missingRequiredItems($user, $action);

        if ($missingItems !== []) {
            return [
                'status' => 'Action failed: you no longer have '.$this->performCityAction->describeRequiredItems($missingItems).'. No rewards were granted.',
                'rewarded' => false,
                'xp' => 0,
            ];
        }

        $round = $work->enemy_id === null ? null : $this->fightEnemy->round($user, $work);

        if ($round !== null && $round['outcome'] !== FightOutcome::Won) {
            return [
                'status' => $round['summary'],
                'rewarded' => $round['outcome'] === FightOutcome::Ongoing,
                'xp' => 0,
                'died' => $round['outcome'] === FightOutcome::Died,
                'fled' => $round['outcome'] === FightOutcome::Fled,
            ];
        }

        // The enemy's XP and loot are the whole reward for a fight, so the action's own reward isn't paid on top.
        if ($round !== null) {
            $questProgress = ($this->recordQuestActionProgress)($user, $action);
            $summary = $questProgress === [] ? $round['summary'] : "{$round['summary']} Job progress: ".implode(', ', $questProgress).'.';

            return ['status' => $summary, 'rewarded' => true, 'xp' => $round['xp']];
        }

        $weather = $work->weather;
        $reward = ($this->performCityAction)($user, $action, $weather, $work->available_at);

        $summary = $reward['items_used'] === ''
            ? "Action completed: +{$reward['xp']} XP"
            : "Action completed: used {$reward['items_used']}, +{$reward['xp']} XP";

        if ($weather->isBad()) {
            $summary .= " (+{$weather->experienceBonusPercent()}% {$weather->label()} bonus)";
        }

        if ($reward['item_name'] !== null) {
            $summary .= $reward['item_lost']
                ? ", {$reward['quantity']} {$reward['item_name']} lost to the {$weather->value}"
                : ", +{$reward['quantity']} {$reward['item_name']}";
        }

        if ($reward['rare_drop_name'] !== null) {
            $summary .= ", rare find: +1 {$reward['rare_drop_name']}";
        }

        if ($reward['health_restored'] > 0) {
            $summary .= ", +{$reward['health_restored']} health";
        }

        if ($reward['levels_gained'] > 0) {
            $summary .= ", {$reward['levels_gained']} level gained";
        }

        foreach ($reward['event_bonuses'] as $eventBonus) {
            $summary .= ", {$eventBonus}";
        }

        $summary .= '.';

        $questProgress = ($this->recordQuestActionProgress)($user, $action);

        if ($questProgress !== []) {
            $summary .= ' Job progress: '.implode(', ', $questProgress).'.';
        }

        return ['status' => $summary, 'rewarded' => true, 'xp' => $reward['xp']];
    }

    private function reasonLoopCannotContinue(User $user, UserWork $work): ?string
    {
        if ($work->boss_contract_id !== null && ! ($work->bossContract()->first()?->isActive() ?? false)) {
            return 'The combat contract is closed.';
        }

        $denialReason = $user->denialReasonForTask('city_action_perform');

        if ($denialReason !== null) {
            return $denialReason;
        }

        try {
            $this->performCityAction->authorize($user, $work->cityAction);
        } catch (AuthorizationException $exception) {
            return $exception->getMessage();
        }

        $nextCycleEndsAt = $work->available_at->addSeconds(
            $this->calculateWorkDuration->forCityAction($user, $work->cityAction),
        );

        return $nextCycleEndsAt->greaterThan($work->created_at->addHours(self::MAX_LOOP_HOURS))
            ? 'You reached the '.self::MAX_LOOP_HOURS.' hour limit. Start the work again to keep going.'
            : null;
    }

    /**
     * End the loop and leave a report. When $startQueuedAction is set, the action queued after this loop (if any)
     * starts now with a fresh hour cap; otherwise the queue goes with the loop.
     *
     * @return array{status:string,rewarded:bool,loop_ended:bool}
     */
    private function endLoop(User $user, UserWork $work, string $status, string $reason, bool $rewarded, bool $startQueuedAction = false): array
    {
        $report = $work->cycles_completed > 0
            ? "{$work->cityAction?->label} stopped after {$work->cycles_completed} ".str('cycle')->plural($work->cycles_completed)." (+{$work->xp_earned} XP). {$reason}"
            : "{$work->cityAction?->label} stopped. {$reason}";

        $queuedActionId = $work->next_city_action_id;

        $work->delete();

        $queueNote = $startQueuedAction ? app(StartQueuedAction::class)($user, $queuedActionId) : null;

        $user->forceFill([
            'last_work_report' => $queueNote === null ? $report : "{$report} {$queueNote}",
        ])->save();

        return ['status' => $queueNote === null ? $status : "{$status} {$queueNote}", 'rewarded' => $rewarded, 'loop_ended' => true];
    }

    /**
     * What a cycle's reward would fetch at a bazaar, for the balance dashboard's scrip-per-hour figures.
     */
    private function bazaarValueOf(?CityAction $action): int
    {
        $itemKey = data_get($action?->reward_profile, 'item_key');
        $basePrice = $itemKey === null ? 0 : (int) Item::query()->where('key', $itemKey)->value('base_price');

        return (int) floor($basePrice * (int) data_get($action?->reward_profile, 'quantity', 1) * (int) config('shop.sell_ratio_percent') / 100);
    }
}
