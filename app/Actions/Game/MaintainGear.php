<?php

namespace App\Actions\Game;

use App\Models\GearCondition;
use App\Models\Item;
use App\Models\User;
use App\ScripSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Gear wears out with use and is repaired at a trade post for scrip, one of the economy's scrip sinks.
 * The rates are in config/shop.php.
 */
class MaintainGear
{
    public function __construct(public TradeAtBazaar $tradeAtBazaar, public RecordScripChange $recordScripChange) {}

    /**
     * A paid work cycle wears down every piece of gear the survivor has on.
     *
     * @return list<string> the names of gear that just broke
     */
    public function wearAfterCycle(User $user): array
    {
        $wear = (int) config('shop.gear_wear_per_cycle');
        $user->loadMissing('equipment.item');

        if ($wear <= 0 || $user->equipment->isEmpty()) {
            return [];
        }

        $broken = [];

        foreach ($user->equipment->pluck('item')->filter()->unique('id') as $item) {
            $condition = GearCondition::query()->firstOrCreate(['user_id' => $user->id, 'item_id' => $item->id], ['durability' => 100]);

            if ($condition->durability <= 0) {
                continue;
            }

            $condition->update(['durability' => max(0, $condition->durability - $wear)]);

            if ($condition->durability === 0) {
                $broken[] = $item->name;
            }
        }

        $user->unsetRelation('gearConditions');

        return $broken;
    }

    /**
     * What it costs to bring a piece of gear back to full durability.
     */
    public function repairCost(User $user, Item $item): int
    {
        $missing = 100 - $user->durabilityOf($item);

        if ($missing <= 0) {
            return 0;
        }

        return max(1, (int) ceil($item->base_price * (int) config('shop.repair_cost_percent') / 100 * $missing / 100));
    }

    /**
     * Repair a piece of gear at a trade post.
     *
     * @return int the scrip it cost
     *
     * @throws AuthorizationException
     */
    public function repair(User $user, Item $item): int
    {
        $restriction = $this->tradeAtBazaar->restriction($user);

        if ($restriction !== null) {
            throw new AuthorizationException($restriction);
        }

        return DB::transaction(function () use ($user, $item): int {
            $condition = GearCondition::query()->where('user_id', $user->id)->where('item_id', $item->id)->lockForUpdate()->first();
            $user->unsetRelation('gearConditions');
            $cost = $this->repairCost($user, $item);

            if ($condition === null || $cost === 0) {
                throw new AuthorizationException("Your {$item->name} doesn't need repairing.");
            }

            $scripHeld = (int) User::query()->whereKey($user->id)->lockForUpdate()->value('scrip');

            if ($scripHeld < $cost) {
                throw new AuthorizationException("Repairing your {$item->name} costs {$cost} scrip and you have {$scripHeld}.");
            }

            ($this->recordScripChange)($user, -$cost, ScripSource::GearRepair, $item, 1);
            $condition->update(['durability' => 100]);
            $user->unsetRelation('gearConditions');

            return $cost;
        });
    }
}
