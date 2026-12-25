<?php

namespace App\Actions\Game;

use App\DuelStatus;
use App\Models\Duel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ChallengeToDuel
{
    public function __construct(
        private EnsureSurvivorsCanDuel $ensureSurvivorsCanDuel,
        private BroadcastDuelUpdate $broadcastDuelUpdate,
    ) {}

    /**
     * Ask another survivor at the same trade post for a duel. The request lapses if it isn't answered in time.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $challenger, User $opponent): Duel
    {
        if ($challenger->is($opponent)) {
            throw new AuthorizationException('You cannot duel yourself.');
        }

        $duel = DB::transaction(function () use ($challenger, $opponent): Duel {
            $challenger = User::query()->lockForUpdate()->findOrFail($challenger->id);
            $city = ($this->ensureSurvivorsCanDuel)($challenger, $opponent, isStarting: false);

            if (! $opponent->accepts_duels) {
                throw new AuthorizationException($opponent->name.' does not take duel requests.');
            }

            if (Duel::query()->awaitingAnswer()->where('challenger_id', $challenger->id)->exists()) {
                throw new AuthorizationException('You already have a duel request out. Withdraw it before sending another.');
            }

            if (Duel::query()->awaitingAnswer()->where('challenger_id', $opponent->id)->where('opponent_id', $challenger->id)->exists()) {
                throw new AuthorizationException($opponent->name.' has already challenged you. Accept their request instead.');
            }

            $wasRefusedRecently = Duel::query()
                ->where('challenger_id', $challenger->id)
                ->where('opponent_id', $opponent->id)
                ->where('status', DuelStatus::Declined)
                ->where('updated_at', '>', now()->subMinutes((int) config('duels.refusal_cooldown_minutes')))
                ->exists();

            if ($wasRefusedRecently) {
                throw new AuthorizationException($opponent->name.' turned you down not long ago. Give them some time before asking again.');
            }

            return Duel::query()->create([
                'challenger_id' => $challenger->id,
                'opponent_id' => $opponent->id,
                'city_id' => $city->id,
                'expires_at' => now()->addMinutes((int) config('duels.request_minutes')),
            ]);
        });

        ($this->broadcastDuelUpdate)($duel);

        return $duel;
    }
}
