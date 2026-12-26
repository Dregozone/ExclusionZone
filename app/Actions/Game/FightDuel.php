<?php

namespace App\Actions\Game;

use App\DuelStatus;
use App\FightOdds;
use App\Models\Duel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * An accepted duel is fought to the end at once, with the same blows as fights against enemies. Both sides
 * start at full duel health, whatever their real health, and nothing is won or lost but ladder rating: the
 * loser only needs a short recovery.
 */
class FightDuel
{
    public function __construct(
        private EnsureSurvivorsCanDuel $ensureSurvivorsCanDuel,
        private FightEnemy $fightEnemy,
        private BroadcastDuelUpdate $broadcastDuelUpdate,
    ) {}

    /**
     * The opponent accepts, and the duel is fought.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $opponent, Duel $duel): Duel
    {
        $duel = DB::transaction(function () use ($opponent, $duel): Duel {
            // Locked in a fixed order, so two duels starting at once can't deadlock or both use the same rating.
            $survivors = User::query()
                ->whereKey([$duel->challenger_id, $duel->opponent_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $duel = Duel::query()->lockForUpdate()->findOrFail($duel->id);

            if ($duel->opponent_id !== $opponent->id || ! $duel->isAwaitingAnswer()) {
                throw new AuthorizationException('That duel request is no longer waiting for you.');
            }

            $challenger = $survivors[$duel->challenger_id];
            $opponent = $survivors[$duel->opponent_id];
            $city = ($this->ensureSurvivorsCanDuel)($opponent, $challenger, isStarting: true);

            $duel->fill([
                ...$this->fight($challenger, $opponent),
                'city_id' => $city->id,
                'status' => DuelStatus::Fought,
                'is_rated' => $this->isRated($challenger, $opponent),
                'fought_at' => now(),
            ]);

            $this->settle($duel, $challenger, $opponent);
            $duel->save();

            return $duel->setRelation('challenger', $challenger)->setRelation('opponent', $opponent);
        });

        ($this->broadcastDuelUpdate)($duel);

        return $duel;
    }

    /**
     * How a duel is likely to go for the survivor: the share of their duel health an average fight should cost them.
     */
    public function odds(User $survivor, User $other): FightOdds
    {
        $health = max(1, (int) config('duels.health'));
        $averageDealt = $this->fightEnemy->averageDuelDamage($survivor, $other);
        $averageTaken = $this->fightEnemy->averageDuelDamage($other, $survivor);

        return FightOdds::forHealthCostPercent($averageTaken * ceil($health / max(0.01, $averageDealt)) / $health * 100);
    }

    /**
     * Trade blows until one side is down or the rounds run out. A coin toss decides who strikes first.
     *
     * @return array{rounds: list<array{by: int, damage: int}>, challenger_health: int, opponent_health: int, winner_id: ?int}
     */
    private function fight(User $challenger, User $opponent): array
    {
        $health = [$challenger->id => (int) config('duels.health'), $opponent->id => (int) config('duels.health')];
        $order = random_int(0, 1) === 0 ? [$challenger, $opponent] : [$opponent, $challenger];
        $blows = [];

        for ($round = 1; $round <= (int) config('duels.maximum_rounds'); $round++) {
            foreach ([$order, array_reverse($order)] as [$striker, $target]) {
                $damage = min($health[$target->id], $this->fightEnemy->duelStrike($striker, $health[$striker->id], $target));
                $health[$target->id] -= $damage;
                $blows[] = ['by' => $striker->id, 'damage' => $damage];

                if ($health[$target->id] === 0) {
                    break 2;
                }
            }
        }

        return [
            'rounds' => $blows,
            'challenger_health' => $health[$challenger->id],
            'opponent_health' => $health[$opponent->id],
            'winner_id' => match ($health[$challenger->id] <=> $health[$opponent->id]) {
                1 => $challenger->id,
                -1 => $opponent->id,
                default => null,
            },
        ];
    }

    private function isRated(User $challenger, User $opponent): bool
    {
        return Duel::query()
            ->between($challenger, $opponent)
            ->where('is_rated', true)
            ->where('fought_at', '>', now()->subDay())
            ->count() < (int) config('duels.rating.rated_duels_per_pair_per_day');
    }

    /**
     * Move both ratings, count the result, and send the loser to recover.
     */
    private function settle(Duel $duel, User $challenger, User $opponent): void
    {
        $challengerScore = match ($duel->winner_id) {
            $challenger->id => 1.0,
            $opponent->id => 0.0,
            default => 0.5,
        };

        $change = $duel->is_rated ? $this->ratingChange($challenger->duel_rating, $opponent->duel_rating, $challengerScore) : 0;

        foreach ([[$challenger, $change, $challengerScore, 'challenger'], [$opponent, -$change, 1 - $challengerScore, 'opponent']] as [$survivor, $survivorChange, $score, $side]) {
            $rating = max(0, $survivor->duel_rating + $survivorChange);
            $duel->{"{$side}_rating_change"} = $rating - $survivor->duel_rating;
            $survivor->duel_rating = $rating;

            if ($duel->is_rated) {
                $column = match ($score) {
                    1.0 => 'duels_won',
                    0.0 => 'duels_lost',
                    default => 'duels_drawn',
                };
                $survivor->{$column}++;
            }

            $recoveryMinutes = (int) config('duels.loser_recovery_minutes');

            if ($score === 0.0 && $recoveryMinutes > 0) {
                $survivor->recovering_until = now()->addMinutes($recoveryMinutes);
            }

            $survivor->save();
        }
    }

    /**
     * Elo: beating someone rated above you moves you further than beating someone below you.
     */
    private function ratingChange(int $rating, int $otherRating, float $score): int
    {
        $expectedScore = 1 / (1 + 10 ** (($otherRating - $rating) / 400));

        return (int) round((int) config('duels.rating.k_factor') * ($score - $expectedScore));
    }
}
