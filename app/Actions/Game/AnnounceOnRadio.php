<?php

namespace App\Actions\Game;

use App\Events\RadioMessageSent;
use App\Models\RadioMessage;

/**
 * Put a system bulletin on channel 7 that no survivor sent, and push it to anyone listening.
 */
class AnnounceOnRadio
{
    public function __invoke(string $body): RadioMessage
    {
        $bulletin = RadioMessage::query()->create([
            'user_id' => null,
            'body' => $body,
            'is_announcement' => true,
        ]);

        // broadcast() sends when its pending broadcast is destroyed, so that has to happen inside rescue().
        rescue(function () use ($bulletin): void {
            broadcast(new RadioMessageSent($bulletin));
        }, report: false);

        return $bulletin;
    }
}
