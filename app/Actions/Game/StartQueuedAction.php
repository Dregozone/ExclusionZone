<?php

namespace App\Actions\Game;

use App\Models\CityAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Start the action a survivor queued, once the work it was waiting on has ended and been removed.
 * The queue is spent either way: a queued action that can't start is cleared with the reason why.
 */
class StartQueuedAction
{
    /**
     * @return string|null What happened to the queued action, for the work report; null when nothing was queued.
     */
    public function __invoke(User $user, ?int $cityActionId): ?string
    {
        if ($cityActionId === null) {
            return null;
        }

        $action = CityAction::query()->find($cityActionId);

        if ($action === null) {
            return 'Your queued action is no longer available, so the queue was cleared.';
        }

        try {
            app(StartUserWork::class)->forCityAction($user->unsetRelation('activeWork')->load('location.city'), $action);
        } catch (AuthorizationException $exception) {
            return "Your queued {$action->label} couldn't start, so the queue was cleared: {$exception->getMessage()}";
        }

        return "Your queued {$action->label} has started.";
    }
}
