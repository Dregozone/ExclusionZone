<?php

namespace App\Actions\Game;

use App\Models\Crew;
use App\Models\CrewStashItem;
use App\Models\CrewStashLog;
use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The crew's shared stash, reachable from any trade post. Every move happens in one transaction with both
 * the survivor's pack row and the stash row locked, so items are never duplicated or lost, and each move
 * is written to the stash log.
 */
class UseCrewStash
{
    /**
     * Why the survivor can't reach the stash right now, or null when they can.
     */
    public function restriction(User $user): ?string
    {
        if ($this->crewOf($user) === null) {
            return 'You are not in a crew.';
        }

        $user->loadMissing('location.city', 'activeWork');

        return match (true) {
            ! ($user->location?->city?->has_trade_post ?? false) => 'The crew stash is kept at trade posts. Find one to reach it.',
            $user->activeWork?->isTravel() === true => 'You are on the road. Wait until you arrive.',
            $user->isHeldByTrouble() => 'Trouble is blocking your way. Deal with it first.',
            default => null,
        };
    }

    /**
     * Move items from the survivor's pack into the stash.
     *
     * @throws AuthorizationException
     */
    public function deposit(User $user, Item $item, int $quantity): CrewStashItem
    {
        $crew = $this->authorize($user, $quantity);

        if ($item->is_quest_item) {
            throw new AuthorizationException("{$item->name} is bound to your quest and can't go in the stash.");
        }

        return DB::transaction(function () use ($user, $crew, $item, $quantity): CrewStashItem {
            $inventoryItem = $user->inventoryItems()->where('item_id', $item->id)->lockForUpdate()->first();

            if ($inventoryItem === null || $inventoryItem->quantity < $quantity) {
                throw new AuthorizationException("You are not carrying {$quantity} {$item->name}.");
            }

            if ((int) $inventoryItem->quantity === $quantity) {
                $inventoryItem->delete();
            } else {
                $inventoryItem->decrement('quantity', $quantity);
            }

            $stashItem = $crew->stashItems()->where('item_id', $item->id)->lockForUpdate()->first()
                ?? $crew->stashItems()->create(['item_id' => $item->id, 'quantity' => 0]);
            $stashItem->increment('quantity', $quantity);

            $this->log($crew, $user, $item, $quantity, CrewStashLog::DEPOSIT);

            return $stashItem;
        });
    }

    /**
     * Move items from the stash into the survivor's pack, within the leader's daily limit.
     *
     * @throws AuthorizationException
     */
    public function withdraw(User $user, Item $item, int $quantity): void
    {
        $crew = $this->authorize($user, $quantity);

        DB::transaction(function () use ($user, $crew, $item, $quantity): void {
            $crew = Crew::query()->whereKey($crew->id)->lockForUpdate()->firstOrFail();
            $remaining = $this->withdrawalsLeftToday($crew, $user);

            if ($remaining !== null && $quantity > $remaining) {
                throw new AuthorizationException($remaining === 0
                    ? 'You have reached your crew\'s withdrawal limit for today.'
                    : "Your crew's limit lets you take {$remaining} more item".($remaining === 1 ? '' : 's').' today.');
            }

            $stashItem = $crew->stashItems()->where('item_id', $item->id)->lockForUpdate()->first();

            if ($stashItem === null || $stashItem->quantity < $quantity) {
                throw new AuthorizationException("The stash doesn't hold {$quantity} {$item->name}.");
            }

            if ($stashItem->quantity === $quantity) {
                $stashItem->delete();
            } else {
                $stashItem->decrement('quantity', $quantity);
            }

            $user->inventoryItems()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0])->increment('quantity', $quantity);

            $this->log($crew, $user, $item, $quantity, CrewStashLog::WITHDRAW);
        });
    }

    /**
     * How many more items the survivor may take today, or null when they have no limit. The leader is never limited.
     */
    public function withdrawalsLeftToday(Crew $crew, User $user): ?int
    {
        if ($crew->withdrawal_limit_per_day === null || $crew->isLedBy($user)) {
            return null;
        }

        $taken = (int) $crew->stashLogs()
            ->where('user_id', $user->id)
            ->where('direction', CrewStashLog::WITHDRAW)
            ->where('created_at', '>', now()->subDay())
            ->sum('quantity');

        return max(0, $crew->withdrawal_limit_per_day - $taken);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(User $user, int $quantity): Crew
    {
        $restriction = $this->restriction($user);

        if ($restriction !== null) {
            throw new AuthorizationException($restriction);
        }

        if ($quantity < 1) {
            throw new AuthorizationException('Choose how many to move.');
        }

        /** @var Crew */
        return $this->crewOf($user);
    }

    private function crewOf(User $user): ?Crew
    {
        return $user->crewMembership()->with('crew')->first()?->crew;
    }

    private function log(Crew $crew, User $user, Item $item, int $quantity, string $direction): void
    {
        $crew->stashLogs()->create([
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => $quantity,
            'direction' => $direction,
        ]);
    }
}
