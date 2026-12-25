<?php

namespace App\Actions\Game;

use App\DuelStatus;
use App\Models\Duel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class TurnDownDuel
{
    public function __construct(private BroadcastDuelUpdate $broadcastDuelUpdate) {}

    /**
     * The challenger withdraws a request, or the opponent declines it.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, Duel $duel): Duel
    {
        $status = $duel->isChallenger($user) ? DuelStatus::Withdrawn : DuelStatus::Declined;

        // Settled in one conditional update, so it can't undo a duel that is being accepted at the same moment.
        $wasWaiting = Duel::query()->awaitingAnswer()->involving($user)->whereKey($duel->id)->update(['status' => $status]) === 1;

        if (! $wasWaiting) {
            throw new AuthorizationException('That duel request is no longer waiting.');
        }

        ($this->broadcastDuelUpdate)($duel->refresh());

        return $duel;
    }

    /**
     * Turn down everything waiting for a survivor who no longer takes duel requests.
     */
    public function all(User $opponent): void
    {
        Duel::query()->awaitingAnswer()->where('opponent_id', $opponent->id)->get()
            ->each(fn (Duel $duel): Duel => $this($opponent, $duel));
    }
}
