<?php

namespace App\Actions\Game;

use App\Models\City;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class EnsureSurvivorsCanDuel
{
    public function __construct(private FightEnemy $fightEnemy) {}

    /**
     * Both survivors must be allowed to fight and stand at the same trade post. The one asking must also be
     * free to fight right now; the other only has to be once the duel starts.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $survivor, User $other, bool $isStarting): City
    {
        $this->fightEnemy->authorize($survivor);

        $busy = $this->busyReason($survivor);

        if ($busy !== null) {
            throw new AuthorizationException($busy);
        }

        if (! $other->canPerformTask('combat_initiate')) {
            throw new AuthorizationException($other->name.' is not allowed to fight.');
        }

        if ($isStarting && ($this->busyReason($other) !== null || $other->health <= $this->fightEnemy->fleeAtHealth())) {
            throw new AuthorizationException($other->name.' is not free to fight right now. Try again once they are.');
        }

        $city = $survivor->location()->with('city')->first()?->city;

        if ($city === null || ! $city->has_trade_post) {
            throw new AuthorizationException('Duels are only fought at trade posts.');
        }

        if ($other->location()->value('city_id') !== $city->id) {
            throw new AuthorizationException($other->name.' is not at the '.$city->city.' trade post.');
        }

        return $city;
    }

    private function busyReason(User $user): ?string
    {
        return match (true) {
            $user->hasActiveWork() => 'Finish or cancel your current work or travel before you duel.',
            $user->recovering_until?->isFuture() ?? false => 'You are still recovering. You can duel again '.$user->recovering_until->diffForHumans().'.',
            $user->isHeldByTrouble() => 'Deal with the trouble in your way before you duel.',
            default => null,
        };
    }
}
