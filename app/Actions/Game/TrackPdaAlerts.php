<?php

namespace App\Actions\Game;

use App\Livewire\RadioChat;
use App\Models\DailyContract;
use App\Models\Duel;
use App\Models\Quest;
use App\Models\RadioMessage;
use App\Models\Trade;
use App\Models\User;
use App\TradeStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is new on the survivor's PDA since they last looked: radio messages from other survivors,
 * trades that changed (such as a request, an accepted request or a new offer on the table), and on
 * the Jobs tab a newly finished daily contract, a newly unlocked story chapter or a job step ready to hand in where they stand,
 * duels (on the trade tab) waiting for an answer or fought by a challenge they sent,
 * and on the Crew tab an invite waiting for an answer. The
 * PDA shows these as a red bell until the tab is opened.
 */
class TrackPdaAlerts
{
    /**
     * The PDA tabs that raise alerts.
     */
    public const TABS = ['radio', 'trade', 'contracts', 'achievements', 'crew'];

    /**
     * @return array{radio: int, trade: int, contracts: int, achievements: int, crew: int}
     */
    public function counts(User $user): array
    {
        return [
            'radio' => $user->canPerformTask('chat_send') ? $this->unreadRadioMessages($user) : 0,
            'trade' => ($user->canPerformTask('trade_create') ? $this->changedTrades($user) : 0)
                + ($user->canPerformTask('combat_initiate') ? $this->newDuels($user) : 0),
            'contracts' => count(array_diff($this->contractsAlertKeys($user), $user->contracts_seen_keys ?? [])),
            'achievements' => $this->unseenAchievements($user),
            'crew' => $user->crewInvites()->count(),
        ];
    }

    /**
     * Achievements unlocked since the survivor last opened them. wherePivot is called on the relation
     * itself: inside when() it would reach the plain query builder, which reads it as a where on a
     * column called "pivot": an unknown-column error on MySQL and Postgres, and always 0 on SQLite.
     */
    private function unseenAchievements(User $user): int
    {
        $achievements = $user->achievements();

        if ($user->achievements_seen_at !== null) {
            $achievements->wherePivot('unlocked_at', '>', $user->achievements_seen_at);
        }

        return $achievements->count();
    }

    /**
     * The survivor has looked at the tab, so everything on it so far is seen.
     */
    public function markSeen(User $user, string $tab): void
    {
        match ($tab) {
            'radio' => $user->forceFill(['radio_seen_message_id' => RadioMessage::query()->max('id')])->save(),
            'trade' => $user->forceFill(['trades_seen_at' => now()])->save(),
            'contracts' => $user->forceFill(['contracts_seen_keys' => $this->contractsAlertKeys($user)])->save(),
            'achievements' => $user->forceFill(['achievements_seen_at' => now()])->save(),
            default => null,
        };
    }

    /**
     * One key for each story chapter the survivor can start and each job step they can hand in where
     * they stand. Opening the Jobs tab remembers these, so only new ones raise the alert.
     *
     * @return list<string>
     */
    private function contractsAlertKeys(User $user): array
    {
        if (! $user->canPerformTask('city_action_perform')) {
            return [];
        }

        $user->loadMissing('location.city', 'userQuests.quest.steps.requiredCityAction', 'inventoryItems', 'troubleEncounter');
        $buildCityMenuData = new BuildCityMenuData;

        return [
            ...app(TrackDailyContracts::class)->forToday($user)
                ->filter->isComplete()
                ->map(fn (DailyContract $contract): string => "daily:{$contract->id}"),
            ...$buildCityMenuData->availableStoryQuests($user)->map(fn (Quest $quest): string => "story:{$quest->id}"),
            ...$buildCityMenuData->questStepActionsFor($user, $user->location?->city)
                ->map(fn (array $stepAction): string => "step:{$stepAction['user_quest_id']}:{$stepAction['step']->id}"),
        ];
    }

    /**
     * Messages from other survivors newer than the last one seen, counted no further back than the radio shows.
     */
    private function unreadRadioMessages(User $user): int
    {
        return RadioMessage::query()
            ->visible()
            ->audibleIn($user->location?->city_id, $user->crewMembership?->crew_id)
            ->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->when($user->radio_seen_message_id !== null, fn (Builder $query) => $query->where('id', '>', $user->radio_seen_message_id))
            ->latest('id')
            ->limit(RadioChat::RECENT_MESSAGE_LIMIT)
            ->get(['id'])
            ->count();
    }

    /**
     * Trades the survivor is part of that changed since they last looked, leaving out requests they sent themselves.
     */
    private function changedTrades(User $user): int
    {
        return Trade::query()
            ->involving($user)
            ->when($user->trades_seen_at !== null, fn (Builder $query) => $query->where('updated_at', '>', $user->trades_seen_at))
            ->whereNot(fn (Builder $query) => $query
                ->where('status', TradeStatus::Pending)
                ->where('initiator_id', $user->id))
            ->when($user->trades_seen_at === null, fn (Builder $query) => $query->whereIn('status', [TradeStatus::Pending, TradeStatus::Open]))
            ->count();
    }

    /**
     * Requests waiting for the survivor's answer, and duels they asked for that were fought since they last looked.
     */
    private function newDuels(User $user): int
    {
        $seenAt = $user->trades_seen_at ?? $user->created_at;

        return Duel::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->awaitingAnswer()->where('opponent_id', $user->id)->where('created_at', '>', $seenAt))
                ->orWhere(fn (Builder $query) => $query->where('challenger_id', $user->id)->where('fought_at', '>', $seenAt)))
            ->count();
    }
}
