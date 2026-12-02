<?php

namespace App\Livewire;

use App\Actions\Game\BuildWorldMapData;
use App\Models\User;
use App\Models\WorldEvent;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('World Map')]
class WorldMap extends Component
{
    /**
     * Cities, routes and the signed-in player's position for the map.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function mapData(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        return (new BuildWorldMapData)($user);
    }

    /**
     * World events running anywhere right now, shown above the map.
     *
     * @return Collection<int, WorldEvent>
     */
    #[Computed]
    public function worldEvents(): Collection
    {
        return WorldEvent::query()->activeAt()->orderBy('ends_at')->get();
    }
}
