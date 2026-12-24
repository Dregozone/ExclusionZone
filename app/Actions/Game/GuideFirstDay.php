<?php

namespace App\Actions\Game;

use App\Models\Item;
use App\Models\Quest;
use App\Models\QuestStep;
use App\Models\User;
use App\Models\UserQuest;
use App\Models\UserWork;
use App\ScripSource;

/**
 * The guided first session for newly registered survivors: a "First Day" quest chain whose steps complete
 * from the real actions (start a loop, collect a cycle, eat, equip, travel, sell), and a fast first win
 * (a short first cycle that always drops a starter item and levels the skill up). Nothing is ever locked,
 * and the chain can be skipped.
 */
class GuideFirstDay
{
    /**
     * Start a newly registered survivor on the chain and line up their fast first win.
     */
    public function enrol(User $user): void
    {
        $quest = $this->quest();

        if ($quest !== null) {
            UserQuest::query()->firstOrCreate(
                ['user_id' => $user->id, 'quest_id' => $quest->id],
                ['status' => 'active', 'current_step_index' => 0],
            );
        }

        $user->forceFill(['first_cycle_boost_pending' => true, 'first_win_pending' => true])->save();
    }

    /**
     * The step the survivor is on, with what the city menu and PDA need to point at it.
     *
     * @return array{number: int, total: int, label: string, hint: string, tab: string|null}|null
     */
    public function currentStep(User $user): ?array
    {
        $userQuest = $user->relationLoaded('userQuests') ? $this->loadedActiveChain($user) : $this->activeChain($user);
        $steps = $userQuest?->quest?->steps;
        $step = $steps?->get($userQuest->current_step_index);

        if ($step === null) {
            return null;
        }

        return [
            'number' => $userQuest->current_step_index + 1,
            'total' => $steps->count(),
            'label' => $step->action_label,
            'hint' => $step->interaction_text,
            'tab' => config("onboarding.steps.{$step->objective_key}.tab"),
        ];
    }

    /**
     * Whether the survivor's current First Day step asks for this objective.
     */
    public function isOnStep(User $user, string $objective): bool
    {
        $userQuest = $this->activeChain($user);

        return $userQuest?->quest?->steps->get($userQuest->current_step_index)?->objective_key === $objective;
    }

    /**
     * The survivor did something the chain asks for. Only the current step counts.
     *
     * @return string|null What the survivor earned, for a status line; null when nothing advanced.
     */
    public function record(User $user, string $objective): ?string
    {
        $userQuest = $this->activeChain($user);
        $steps = $userQuest?->quest?->steps;

        /** @var QuestStep|null $step */
        $step = $steps?->get($userQuest->current_step_index);

        if ($step === null || $step->objective_key !== $objective) {
            return null;
        }

        $reward = config("onboarding.steps.{$objective}");
        $rewards = $this->payStepReward($user, (int) ($reward['reward_scrip'] ?? 0), $reward['reward_item'] ?? null);
        $isLast = $userQuest->current_step_index + 1 >= $steps->count();

        $userQuest->forceFill($isLast
            ? ['status' => 'completed', 'completed_at' => now(), 'current_step_index' => $userQuest->current_step_index + 1]
            : ['current_step_index' => $userQuest->current_step_index + 1])->save();

        if ($isLast) {
            app(AwardAchievement::class)->check($user, 'quest_completed', ['quest_name' => (string) config('onboarding.quest_name')]);
        }

        return $isLast
            ? "First day done! {$rewards}. The Zone is yours."
            : "First day: {$step->action_label} done ({$rewards}).";
    }

    /**
     * Leave the chain. Nothing was ever locked, so this only hides the guidance.
     */
    public function skip(User $user): void
    {
        $this->activeChain($user)?->forceFill(['status' => 'skipped'])->save();
    }

    /**
     * The first cycle a new survivor starts is short. Only ever once.
     */
    public function boostFirstCycle(User $user, int $durationSeconds): int
    {
        if (! $user->first_cycle_boost_pending) {
            return $durationSeconds;
        }

        $user->forceFill(['first_cycle_boost_pending' => false])->save();

        return min($durationSeconds, (int) config('onboarding.first_cycle_seconds'));
    }

    /**
     * The first cycle a new survivor finishes always drops the starter item and levels the skill up.
     *
     * @return string|null The celebration, also left as a toast; null if the first win was already had.
     */
    public function grantFirstWin(User $user, UserWork $work): ?string
    {
        if (! $user->first_win_pending) {
            return null;
        }

        $parts = [];
        $starter = Item::query()->where('key', config('onboarding.starter_item'))->first();

        if ($starter !== null) {
            $quantity = (int) config('onboarding.starter_item_quantity');
            $this->giveItem($user, $starter, $quantity);
            $parts[] = "+{$quantity} {$starter->name}";
        }

        $skillProgress = $work->skill_key === null ? null : $user->skills()->with('skill')->whereHas('skill', fn ($query) => $query->where('key', $work->skill_key))->first();

        if ($skillProgress !== null) {
            $skillProgress->gainExperience($skillProgress->xpToNextLevel());
            $parts[] = "{$skillProgress->skill->display_name} level {$skillProgress->level}";
        }

        $celebration = 'Your first haul! '.implode(', ', $parts).'. Every cycle from here pays out on its own, even while you are away.';

        $user->forceFill(['first_win_pending' => false, 'first_win_report' => $celebration])->save();

        return $celebration;
    }

    private function payStepReward(User $user, int $scrip, ?string $itemKey): string
    {
        $parts = [];

        if ($scrip > 0) {
            app(RecordScripChange::class)($user, $scrip, ScripSource::FirstDayReward);
            $parts[] = "+{$scrip} scrip";
        }

        $item = $itemKey === null ? null : Item::query()->where('key', $itemKey)->first();

        if ($item !== null) {
            $this->giveItem($user, $item, 1);
            $parts[] = "+1 {$item->name}";
        }

        return $parts === [] ? 'well done' : implode(', ', $parts);
    }

    private function giveItem(User $user, Item $item, int $quantity): void
    {
        $inventoryItem = $user->inventoryItems()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0]);
        $inventoryItem->increment('quantity', $quantity);
    }

    private function activeChain(User $user): ?UserQuest
    {
        $quest = $this->quest();

        if ($quest === null) {
            return null;
        }

        return UserQuest::query()
            ->with('quest.steps')
            ->whereBelongsTo($user)
            ->where('quest_id', $quest->id)
            ->where('status', 'active')
            ->first();
    }

    /**
     * The active chain picked from quests the city menu has just loaded, which saves two queries on every visit.
     */
    private function loadedActiveChain(User $user): ?UserQuest
    {
        $user->loadMissing('userQuests.quest.steps');

        return $user->userQuests->first(fn (UserQuest $userQuest): bool => $userQuest->status === 'active'
            && $userQuest->quest?->quest_type === 'tutorial'
            && $userQuest->quest->name === config('onboarding.quest_name'));
    }

    private function quest(): ?Quest
    {
        return Quest::query()
            ->where('quest_type', 'tutorial')
            ->where('name', config('onboarding.quest_name'))
            ->first();
    }
}
