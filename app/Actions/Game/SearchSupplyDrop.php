<?php

namespace App\Actions\Game;

use App\Models\Item;
use App\Models\User;
use App\Models\WorldEvent;
use App\Models\WorldEventClaim;
use App\ScripSource;
use App\WorldEventType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A supply drop's special action: every survivor in the city can search the crate once while it lasts.
 */
class SearchSupplyDrop
{
    /**
     * @return string what the survivor found
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, WorldEvent $event): string
    {
        $cityId = $user->location()->value('city_id');

        if ($event->type !== WorldEventType::SupplyDrop || ! $event->isActive() || $cityId === null || ! $event->covers((int) $cityId)) {
            throw new AuthorizationException('There is no supply drop here to search.');
        }

        if ($user->hasActiveWork() || $user->isHeldByTrouble() || $user->recoveryRestriction() !== null) {
            throw new AuthorizationException($user->cityActionRestriction() ?? 'You cannot search the crate right now.');
        }

        try {
            return DB::transaction(function () use ($user, $event): string {
                WorldEventClaim::query()->create(['world_event_id' => $event->id, 'user_id' => $user->id]);

                $found = [];
                $loot = collect(data_get($event->modifiers, 'loot', []));
                $items = Item::query()->whereIn('key', $loot->pluck('item_key'))->get()->keyBy('key');

                foreach ($loot as $entry) {
                    $item = $items->get($entry['item_key']);

                    if ($item === null || (int) $entry['quantity'] < 1) {
                        continue;
                    }

                    $user->inventoryItems()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0])
                        ->increment('quantity', (int) $entry['quantity']);
                    $found[] = "{$entry['quantity']}x {$item->name}";
                }

                $scrip = (int) data_get($event->modifiers, 'scrip', 0);

                if ($scrip > 0) {
                    app(RecordScripChange::class)($user, $scrip, ScripSource::SupplyDrop);
                    $found[] = "{$scrip} scrip";
                }

                return 'You pried open the supply crate: '.($found === [] ? 'it was already picked clean.' : implode(', ', $found).'.');
            });
        } catch (UniqueConstraintViolationException) {
            throw new AuthorizationException('You already searched this supply drop.');
        }
    }

    public function hasSearched(User $user, WorldEvent $event): bool
    {
        return WorldEventClaim::query()->where('world_event_id', $event->id)->where('user_id', $user->id)->exists();
    }
}
