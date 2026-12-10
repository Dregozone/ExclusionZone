<?php

namespace App\Actions\Game;

use App\Models\CityAction;
use App\Models\Item;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserSkill;
use App\Models\WorldEvent;
use App\Weather;
use App\WorldEventType;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Lottery;

class PerformCityAction
{
    public function __construct(
        public TrackSurvivalNeeds $trackSurvivalNeeds = new TrackSurvivalNeeds,
    ) {}

    /**
     * World events running in the action's city when the cycle ended ($at, now by default) add to it:
     * a fish run pays more fishing experience and a bigger catch, and a radiation storm can turn up a
     * rare find while scavenging.
     *
     * Late-game actions can also have a rare drop (reward_profile.rare_drop), rolled each cycle on top of the usual reward.
     *
     * @return array{xp:int,item_name:?string,quantity:int,levels_gained:int,item_lost:bool,items_used:string,health_restored:int,event_bonuses:list<string>,rare_drop_name:?string}
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, CityAction $action, Weather $weather = Weather::Clear, ?CarbonInterface $at = null): array
    {
        $skillProgress = $this->authorize($user, $action);
        $requiredItems = $this->requiredItemsFor($user, $action);
        $eventBonuses = [];

        $reward = $action->reward_profile;
        $fishRunBonus = $this->fishRunBonusPercents($action, $at);
        $xp = (int) ceil((int) data_get($reward, 'xp', 10) * (100 + $weather->experienceBonusPercent() + $fishRunBonus['xp']) / 100);
        $quantity = (int) ceil((int) data_get($reward, 'quantity', 1) * (100 + $fishRunBonus['yield']) / 100);

        if ($fishRunBonus['xp'] > 0 || $fishRunBonus['yield'] > 0) {
            $eventBonuses[] = 'fish run bonus';
        }

        $rareFind = $this->rollRareFind($action, $at);
        $itemKey = data_get($reward, 'item_key');
        $levelsGained = 0;
        $itemName = null;
        $itemLost = false;
        $healthBefore = $user->health;
        $rareDrop = $this->rollRareDrop($action);

        DB::transaction(function () use ($user, $action, $requiredItems, $skillProgress, $xp, $quantity, $itemKey, $weather, $rareFind, $rareDrop, &$levelsGained, &$itemName, &$itemLost): void {
            $this->consumeRequiredItems($user, $requiredItems);

            $levelsGained = $skillProgress->gainExperience($xp);

            if ($itemKey !== null && $quantity > 0) {
                $item = Item::query()->where('key', $itemKey)->firstOrFail();
                $itemName = $item->name;
                $itemLost = $this->isItemLostToWeather($weather);

                if (! $itemLost) {
                    $inventoryItem = $user->inventoryItems()->firstOrCreate(
                        ['item_id' => $item->id],
                        ['quantity' => 0],
                    );

                    $inventoryItem->increment('quantity', $quantity);
                }
            }

            if ($rareFind !== null) {
                $user->inventoryItems()->firstOrCreate(['item_id' => $rareFind->id], ['quantity' => 0])->increment('quantity');
            }

            if ($rareDrop !== null) {
                $user->inventoryItems()->firstOrCreate(['item_id' => $rareDrop->id], ['quantity' => 0])->increment('quantity');
            }

            if ($this->healthRestoredBy($action) > 0) {
                $this->trackSurvivalNeeds->relieve($user, 0, 0, $this->healthRestoredBy($action));
            }

            $user->location()->update([
                'updated_at' => now(),
            ]);
        });

        return [
            'xp' => $xp,
            'item_name' => $itemName,
            'quantity' => $quantity,
            'levels_gained' => $levelsGained,
            'item_lost' => $itemLost,
            'items_used' => $this->describeRequiredItems($requiredItems),
            'health_restored' => $user->health - $healthBefore,
            'event_bonuses' => $rareFind === null ? $eventBonuses : [...$eventBonuses, "radiation storm find: +1 {$rareFind->name}"],
            'rare_drop_name' => $rareDrop?->name,
        ];
    }

    /**
     * Extra experience and catch, in percent, from fish runs over the action's city.
     *
     * @return array{xp: int, yield: int}
     */
    public function fishRunBonusPercents(CityAction $action, ?CarbonInterface $at = null): array
    {
        $fishRuns = WorldEvent::affecting($action->city_id, WorldEventType::FishRun, $at)
            ->filter(fn (WorldEvent $event): bool => data_get($event->modifiers, 'skill_key') === $action->skill_key);

        return [
            'xp' => (int) $fishRuns->sum(fn (WorldEvent $event): int => (int) data_get($event->modifiers, 'xp_bonus_percent', 0)),
            'yield' => (int) $fishRuns->sum(fn (WorldEvent $event): int => (int) data_get($event->modifiers, 'yield_bonus_percent', 0)),
        ];
    }

    /**
     * During a radiation storm, scavenging can turn up a rare find on top of the usual reward.
     */
    private function rollRareFind(CityAction $action, ?CarbonInterface $at): ?Item
    {
        if ($action->skill_key !== 'scavenging') {
            return null;
        }

        foreach (WorldEvent::affecting($action->city_id, WorldEventType::RadiationStorm, $at) as $storm) {
            $chancePercent = (int) data_get($storm->modifiers, 'rare_find_chance_percent', 0);
            $itemKeys = (array) data_get($storm->modifiers, 'rare_find_item_keys', []);

            if ($chancePercent > 0 && $itemKeys !== [] && Lottery::odds(min(100, $chancePercent), 100)->choose()) {
                return Item::query()->whereIn('key', $itemKeys)->inRandomOrder()->first();
            }
        }

        return null;
    }

    /**
     * The action's rare drop, if it has one and this cycle's roll found it.
     */
    private function rollRareDrop(CityAction $action): ?Item
    {
        $rareDrop = data_get($action->reward_profile, 'rare_drop');
        $chancePercent = (int) data_get($rareDrop, 'chance_percent', 0);

        if (! is_array($rareDrop) || $chancePercent <= 0 || ! Lottery::odds(min(100, $chancePercent), 100)->choose()) {
            return null;
        }

        return Item::query()->where('key', $rareDrop['item_key'] ?? null)->first();
    }

    /**
     * How much health each cycle of a healing action, such as a field clinic, gives back.
     */
    public function healthRestoredBy(CityAction $action): int
    {
        return (int) data_get($action->reward_profile, 'health', 0);
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(User $user, CityAction $action): UserSkill
    {
        $user->loadMissing('location.city', 'skills.skill');

        if ($user->location?->city_id !== $action->city_id) {
            throw new AuthorizationException('You can only perform actions in your current city.');
        }

        $skillProgress = $user->skillFor($action->skill_key) ?? $this->createSkillProgress($user, $action->skill_key);

        if ($skillProgress->level < $action->min_level) {
            throw new AuthorizationException('Your skill level is too low for that action.');
        }

        $missingItems = $this->missingRequiredItems($user, $action);

        if ($missingItems !== []) {
            throw new AuthorizationException('You need '.$this->describeRequiredItems($missingItems).' to do that.');
        }

        $missingGear = $this->missingGearFor($user, $action);

        if ($missingGear !== []) {
            throw new AuthorizationException('You need to wear '.$this->describeGear($missingGear).' to do that.');
        }

        if ($this->healthRestoredBy($action) > 0 && $user->health >= (int) config('survival.maximum')) {
            throw new AuthorizationException('You are not hurt, so there is nothing to patch up.');
        }

        return $skillProgress;
    }

    /**
     * The items an action uses up, with how many of each the player is carrying.
     *
     * A screen listing many actions can pass the items (keyed by item key) and the quantities carried
     * (keyed by item id) it already loaded, so each action doesn't ask the database again.
     *
     * @param  Collection<string, Item>|null  $itemsByKey
     * @param  Collection<int, int>|null  $ownedByItemId
     * @return array<int, array{item: Item, quantity: int, owned: int}>
     */
    public function requiredItemsFor(User $user, CityAction $action, ?Collection $itemsByKey = null, ?Collection $ownedByItemId = null): array
    {
        $quantitiesByItemKey = collect($action->required_items ?? [])
            ->mapWithKeys(fn (array $requiredItem): array => [$requiredItem['item_key'] => (int) $requiredItem['quantity']]);

        if ($quantitiesByItemKey->isEmpty()) {
            return [];
        }

        $items = $itemsByKey === null
            ? Item::query()->whereIn('key', $quantitiesByItemKey->keys())->get()
            : $itemsByKey->filter(fn (Item $item): bool => $quantitiesByItemKey->has($item->key))->values();
        $ownedByItemId ??= $user->inventoryItems()->whereIn('item_id', $items->modelKeys())->pluck('quantity', 'item_id');

        return $items
            ->map(fn (Item $item): array => [
                'item' => $item,
                'quantity' => $quantitiesByItemKey[$item->key],
                'owned' => (int) ($ownedByItemId[$item->id] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * The gear an action needs worn or held, with whether the survivor is wearing each piece. Gear is
     * not used up, and every piece listed has to be worn at the same time.
     *
     * @return array<int, array{item: Item, worn: bool}>
     */
    public function requiredGearFor(User $user, CityAction $action): array
    {
        $itemKeys = $action->required_gear ?? [];

        if ($itemKeys === []) {
            return [];
        }

        $wornItemIds = $user->wornItems()->pluck('id')->all();

        return Item::query()
            ->whereIn('key', $itemKeys)
            ->get()
            ->sortBy(fn (Item $item): int => (int) array_search($item->key, $itemKeys, true))
            ->map(fn (Item $item): array => ['item' => $item, 'worn' => in_array($item->id, $wornItemIds, true)])
            ->values()
            ->all();
    }

    /**
     * @return array<int, Item>
     */
    public function missingGearFor(User $user, CityAction $action): array
    {
        return collect($this->requiredGearFor($user, $action))
            ->reject(fn (array $gear): bool => $gear['worn'])
            ->pluck('item')
            ->all();
    }

    /**
     * @param  array<int, Item>  $items
     */
    public function describeGear(array $items): string
    {
        return collect($items)->pluck('name')->join(', ', ' and ');
    }

    /**
     * @return array<int, array{item: Item, quantity: int, owned: int}>
     */
    public function missingRequiredItems(User $user, CityAction $action): array
    {
        return array_values(array_filter(
            $this->requiredItemsFor($user, $action),
            fn (array $requiredItem): bool => $requiredItem['owned'] < $requiredItem['quantity'],
        ));
    }

    /**
     * @param  array<int, array{item: Item, quantity: int, owned: int}>  $requiredItems
     */
    public function describeRequiredItems(array $requiredItems): string
    {
        return collect($requiredItems)
            ->map(fn (array $requiredItem): string => $requiredItem['quantity'].'x '.$requiredItem['item']->name)
            ->implode(', ');
    }

    /**
     * @param  array<int, array{item: Item, quantity: int, owned: int}>  $requiredItems
     *
     * @throws AuthorizationException
     */
    private function consumeRequiredItems(User $user, array $requiredItems): void
    {
        foreach ($requiredItems as $requiredItem) {
            $inventoryItem = $user->inventoryItems()
                ->where('item_id', $requiredItem['item']->id)
                ->lockForUpdate()
                ->first();

            if ($inventoryItem === null || $inventoryItem->quantity < $requiredItem['quantity']) {
                throw new AuthorizationException('You need '.$this->describeRequiredItems([$requiredItem]).' to do that.');
            }

            if ($inventoryItem->quantity <= $requiredItem['quantity']) {
                $inventoryItem->delete();
            } else {
                $inventoryItem->decrement('quantity', $requiredItem['quantity']);
            }
        }
    }

    private function isItemLostToWeather(Weather $weather): bool
    {
        if ($weather->itemLossChancePercent() === 0) {
            return false;
        }

        return Lottery::odds($weather->itemLossChancePercent(), 100)->choose();
    }

    public function createSkillProgress(User $user, string $skillKey): UserSkill
    {
        $skill = Skill::query()->where('key', $skillKey)->firstOrFail();

        return $user->skills()->create([
            'skill_id' => $skill->id,
            'level' => 1,
            'xp' => 0,
        ]);
    }

    /**
     * Add XP to a skill, levelling it up as often as the XP allows.
     */
    public function applyExperience(UserSkill $skillProgress, int $xp): int
    {
        return $skillProgress->gainExperience($xp);
    }
}
