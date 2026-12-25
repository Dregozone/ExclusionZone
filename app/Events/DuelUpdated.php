<?php

namespace App\Events;

use App\Models\Duel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DuelUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Duel $duel) {}

    /**
     * Both duellists hear about every change on their own private channel.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.'.$this->duel->challenger_id),
            new PrivateChannel('App.Models.User.'.$this->duel->opponent_id),
        ];
    }

    /**
     * Listeners re-read the duel themselves, so only its id and status go over the wire.
     *
     * @return array{id:int, status:string}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->duel->id,
            'status' => $this->duel->status->value,
        ];
    }
}
