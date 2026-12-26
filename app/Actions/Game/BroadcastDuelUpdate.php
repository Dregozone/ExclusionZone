<?php

namespace App\Actions\Game;

use App\Events\DuelUpdated;
use App\Models\Duel;
use Throwable;

class BroadcastDuelUpdate
{
    /**
     * Push a duel change to both survivors; a broadcasting outage must never undo the change itself.
     */
    public function __invoke(Duel $duel): void
    {
        try {
            broadcast(new DuelUpdated($duel))->toOthers();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
