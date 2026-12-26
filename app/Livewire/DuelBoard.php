<?php

namespace App\Livewire;

use App\Actions\Game\ChallengeToDuel;
use App\Actions\Game\FightDuel;
use App\Actions\Game\TrackPdaAlerts;
use App\Actions\Game\TurnDownDuel;
use App\DuelStatus;
use App\FightOdds;
use App\Models\City;
use App\Models\Duel;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The Duel side of the trade board: challenge a survivor at the same trade post, answer a challenge, and
 * see how recent duels went.
 */
class DuelBoard extends Component
{
    public const NEARBY_PLAYER_LIMIT = 15;

    public const RECENT_DUEL_LIMIT = 5;

    /**
     * Duel changes arrive on the survivor's own private channel.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        return ['echo-private:App.Models.User.'.$this->player()->id.',DuelUpdated' => 'refreshDuels'];
    }

    #[Computed]
    public function city(): ?City
    {
        return $this->player()->location()->with('city')->first()?->city;
    }

    /**
     * Survivors at this trade post who take duel requests, most recently active first, with the odds against each.
     *
     * @return Collection<int, array{survivor: User, odds: FightOdds}>
     */
    #[Computed]
    public function survivorsHere(): Collection
    {
        if (! $this->city?->has_trade_post) {
            return collect();
        }

        return User::query()
            ->whereKeyNot($this->player()->id)
            ->where('accepts_duels', true)
            ->whereHas('location', fn ($query) => $query->where('city_id', $this->city->id))
            ->orderByDesc('last_active_at')
            ->orderBy('name')
            ->limit(self::NEARBY_PLAYER_LIMIT)
            ->with([...User::NAMEPLATE_RELATIONS, 'skills.skill', 'equipment.item', 'gearConditions'])
            ->get()
            ->toBase()
            ->map(fn (User $survivor): array => ['survivor' => $survivor, 'odds' => $this->oddsAgainst($survivor)]);
    }

    #[Computed]
    public function outgoingRequest(): ?Duel
    {
        return Duel::query()
            ->awaitingAnswer()
            ->where('challenger_id', $this->player()->id)
            ->with($this->survivorsWithNameplates())
            ->first();
    }

    /**
     * @return Collection<int, Duel>
     */
    #[Computed]
    public function incomingRequests(): Collection
    {
        return Duel::query()
            ->awaitingAnswer()
            ->where('opponent_id', $this->player()->id)
            ->with($this->survivorsWithNameplates())
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, Duel>
     */
    #[Computed]
    public function recentDuels(): Collection
    {
        return Duel::query()
            ->involving($this->player())
            ->where('status', DuelStatus::Fought)
            ->with($this->survivorsWithNameplates())
            ->latest('fought_at')
            ->latest('id')
            ->limit(self::RECENT_DUEL_LIMIT)
            ->get();
    }

    public function oddsAgainst(User $survivor): FightOdds
    {
        return app(FightDuel::class)->odds($this->player(), $survivor);
    }

    public function challenge(int $userId, ChallengeToDuel $challengeToDuel): void
    {
        $this->attempt(function () use ($userId, $challengeToDuel): void {
            $opponent = User::query()->findOrFail($userId);
            $challengeToDuel($this->player(), $opponent);
            $this->toast('success', "You challenged {$opponent->name} to a duel.");
        });
    }

    public function accept(int $duelId, FightDuel $fightDuel): void
    {
        $this->attempt(function () use ($duelId, $fightDuel): void {
            $duel = $fightDuel($this->player(), $this->duelFor($duelId));
            $rival = $duel->challenger->name;

            match ($duel->resultFor($this->player())) {
                'won' => $this->toast('success', "You beat {$rival}."),
                'lost' => $this->toast('warning', "{$rival} beat you. Take a few minutes to recover."),
                'drew' => $this->toast('success', "You and {$rival} fought to a draw."),
            };
        });
    }

    public function turnDown(int $duelId, TurnDownDuel $turnDownDuel): void
    {
        $this->attempt(function () use ($duelId, $turnDownDuel): void {
            $duel = $turnDownDuel($this->player(), $this->duelFor($duelId));
            $this->toast('success', $duel->status === DuelStatus::Declined ? 'Duel declined.' : 'Duel request withdrawn.');
        });
    }

    public function refreshDuels(): void
    {
        $this->player()->refresh();
        unset($this->city, $this->survivorsHere, $this->outgoingRequest, $this->incomingRequests, $this->recentDuels);
    }

    /**
     * Run a duel action, turning a refusal into a toast.
     */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (AuthorizationException $exception) {
            $this->toast('danger', $exception->getMessage());
        }

        app(TrackPdaAlerts::class)->markSeen($this->player(), 'trade');
        $this->refreshDuels();
        $this->dispatch('duels-changed');
    }

    private function toast(string $variant, string $text): void
    {
        Flux::toast(variant: $variant, text: $text, duration: 10000);
    }

    /**
     * Only duels the survivor is part of can be looked up, so other duels stay hidden.
     */
    private function duelFor(int $duelId): Duel
    {
        return Duel::query()->involving($this->player())->findOrFail($duelId);
    }

    /**
     * Both sides of a duel, with what their names need to show premium flair.
     *
     * @return list<string>
     */
    private function survivorsWithNameplates(): array
    {
        return collect(['challenger', 'opponent'])
            ->flatMap(fn (string $side): array => [
                $side,
                ...array_map(fn (string $nested): string => "{$side}.{$nested}", User::NAMEPLATE_RELATIONS),
            ])
            ->all();
    }

    private function player(): User
    {
        /** @var User */
        return auth()->user();
    }
}
