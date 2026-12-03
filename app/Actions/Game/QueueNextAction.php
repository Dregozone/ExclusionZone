<?php

namespace App\Actions\Game;

use App\Models\CityAction;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Queue one city action to start when the survivor's current work loop or route ends. Only one can wait,
 * so the loop's hour cap still means something. Its requirements are checked when it starts, not now.
 */
class QueueNextAction
{
    /**
     * @throws AuthorizationException
     */
    public function __invoke(User $user, CityAction $action): UserWork
    {
        $work = $user->activeWork()->first();

        if ($work === null || ! ($work->isCityAction() || $work->isTravel())) {
            throw new AuthorizationException('You can only queue an action while a work loop or a journey is running.');
        }

        if ($work->is_retreat) {
            throw new AuthorizationException('You are running from trouble. Queue your next action once you are safe.');
        }

        $cityId = $this->cityTheQueueStartsIn($work);

        if ($action->city_id !== $cityId) {
            throw new AuthorizationException($work->isTravel()
                ? 'You can only queue an action in the city your route ends in.'
                : 'You can only queue an action in the city you are working in.');
        }

        $work->forceFill(['next_city_action_id' => $action->id])->save();

        return $work;
    }

    /**
     * @throws AuthorizationException
     */
    public function clear(User $user): void
    {
        $work = $user->activeWork()->first();

        if ($work?->next_city_action_id === null) {
            throw new AuthorizationException('Nothing is queued.');
        }

        $work->forceFill(['next_city_action_id' => null])->save();
    }

    /**
     * Where the queued action would start: the city of the running loop, or the last stop of the route.
     */
    public function cityTheQueueStartsIn(UserWork $work): ?int
    {
        if ($work->isCityAction()) {
            return $work->origin_city_id;
        }

        $queuedCityIds = $work->queuedCityIds();

        return $queuedCityIds === [] ? $work->destination_city_id : end($queuedCityIds);
    }
}
