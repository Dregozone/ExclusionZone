<?php

namespace App\Actions\Game;

use App\EquipSlot;
use App\Models\Achievement;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\InventoryItem;
use App\Models\Item;
use App\Models\PremiumCosmetic;
use App\Models\Quest;
use App\Models\QuestStep;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserEquipment;
use App\Models\UserQuest;
use App\Models\UserSkill;
use App\Models\UserWork;
use App\Models\WorldEvent;
use App\Weather;
use App\WorldEventType;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BuildCityMenuData
{
    /**
     * PDA tabs that are built only when the survivor first opens them, so the city menu stays small.
     */
    public const LAZY_PDA_TABS = ['skills', 'pack', 'gear', 'bazaar', 'contracts', 'achievements', 'crew', 'premium'];

    /**
     * @return array<string, mixed>
     */
    public function __invoke(User $user): array
    {
        $this->loadSurvivor($user);

        return $this->cityMenu($user);
    }

    /**
     * The data one lazily loaded PDA tab needs.
     *
     * @return array<string, mixed>
     */
    public function pdaTab(User $user, string $tab): array
    {
        $this->loadSurvivor($user);

        return [
            'player' => $user,
            ...match ($tab) {
                'skills' => ['skills' => $user->skills->sortBy(fn ($skill) => $skill->skill?->display_name)->values()],
                'pack' => ['inventory' => $user->inventoryItems->filter(fn (InventoryItem $inventoryItem): bool => $inventoryItem->item !== null && $inventoryItem->quantity > 0)->sortBy(fn ($item) => $item->item?->name)->values()],
                'gear' => ['gear' => $this->gearFor($user)],
                'bazaar' => ['bazaar' => $this->bazaarFor($user)],
                'contracts' => [
                    'jobs' => $this->jobsDataFor($user),
                    'dailyContracts' => app(TrackDailyContracts::class)->forToday($user),
                    'contractStreak' => app(TrackDailyContracts::class)->streakFor($user),
                ],
                'achievements' => ['achievements' => $this->achievementsFor($user)],
                'crew' => [
                    'crew' => $user->crewMembership()->with('crew')->first()?->crew?->loadCount('memberships'),
                    'crewInvites' => $user->crewInvites()->with(['crew' => fn ($query) => $query->withCount('memberships'), 'inviter:id,name'])->latest('id')->get(),
                ],
                'premium' => [
                    'ownedCosmeticIds' => $ownedCosmeticIds = $user->cosmetics()->pluck('premium_cosmetics.id'),
                    'cosmeticPresets' => $user->cosmeticPresets()->get(['id', 'slot']),
                    'cosmetics' => PremiumCosmetic::query()
                        ->where(fn ($query) => $query->inSeason()->orWhereIn('id', $ownedCosmeticIds))
                        ->orderBy('cosmetic_type')
                        ->orderBy('recruiting_reward')
                        ->orderBy('lifetime_only')
                        ->orderBy('months_required')
                        ->orderBy('name')
                        ->get()
                        ->mapToGroups(fn (PremiumCosmetic $cosmetic): array => [$cosmetic->cosmetic_type => $cosmetic]),
                ],
            },
        ];
    }

    /**
     * Load everything about the survivor the city menu and PDA read, in one go.
     */
    private function loadSurvivor(User $user): void
    {
        $user->load([
            'role.tasks',
            'location.city.country',
            'skills.skill',
            'inventoryItems.item.bonusSkill',
            'equipment.item.bonusSkill',
            'activeWork.cityAction.skill',
            'activeWork.originCity',
            'activeWork.destinationCity',
            'activeWork.skill',
            'activeWork.offeredItem',
            'activeWork.enemy',
            'cosmeticLoadout.outfitSkin',
            'cosmeticLoadout.uiTheme',
            'cosmeticLoadout.profileFlair',
            'cosmeticLoadout.pdaSkin',
            'userQuests.quest.steps.city',
            'userQuests.quest.steps.requiredItem',
            'userQuests.quest.steps.requiredCityAction',
            'userQuests.quest.rewardSkill',
            'userQuests.quest.rewardItem',
            'troubleEncounter.troubleType.skill',
            'troubleEncounter.originCity',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cityMenu(User $user): array
    {
        $location = $user->location;
        $city = $location?->city?->loadMissing('country');
        $activeWork = $user->activeWork;
        $cityActionRestriction = $user->cityActionRestriction();
        $canPerformCityActions = $cityActionRestriction === null;
        $cityActions = $city === null
            ? collect()
            : CityAction::query()
                ->with('skill')
                ->whereBelongsTo($city)
                ->orderBy('label')
                ->get();
        // One query for every item the actions here reward or use up, instead of one per action.
        $actionItemsByKey = Item::query()
            ->whereIn('key', $cityActions
                ->flatMap(fn (CityAction $action): array => [
                    data_get($action->reward_profile, 'item_key'),
                    ...array_column($action->required_items ?? [], 'item_key'),
                ])
                ->filter()
                ->unique()
                ->values())
            ->get()
            ->keyBy('key');
        $rewardItemNames = $actionItemsByKey->map(fn (Item $item): string => $item->name);
        $ownedByItemId = $user->inventoryItems->mapWithKeys(fn (InventoryItem $inventoryItem): array => [$inventoryItem->item_id => (int) $inventoryItem->quantity]);
        $fightEnemy = app(FightEnemy::class);
        $enemiesBySkill = $city === null
            ? collect()
            : Enemy::query()->ordinary()->whereBelongsTo($city)->orderBy('name')->get()->groupBy('skill_key')->map(
                fn (Collection $enemies): Collection => $enemies
                    ->map(fn (Enemy $enemy): array => ['name' => $enemy->name, 'level' => $enemy->level, ...$fightEnemy->odds($user, $enemy)]),
            );

        return [
            'player' => $user,
            'location' => $location,
            'city' => $city,
            'country' => $city?->country,
            'can_perform_city_actions' => $canPerformCityActions,
            'city_action_restriction' => $cityActionRestriction,
            'active_work' => $activeWork === null ? null : $this->activeWorkData($user, $activeWork),
            'last_work_report' => $user->last_work_report,
            'death_report' => $user->death_report,
            'first_day' => app(GuideFirstDay::class)->currentStep($user),
            'trouble' => $this->troubleDataFor($user),
            'recovery' => $this->recoveryFor($user),
            'actions' => $cityActions->map(function (CityAction $action) use ($user, $cityActionRestriction, $enemiesBySkill, $rewardItemNames, $actionItemsByKey, $ownedByItemId): array {
                $performCityAction = new PerformCityAction;
                $requiredItems = $performCityAction->requiredItemsFor($user, $action, $actionItemsByKey, $ownedByItemId);
                $missingItems = array_values(array_filter($requiredItems, fn (array $requiredItem): bool => $requiredItem['owned'] < $requiredItem['quantity']));
                $requiredGear = $performCityAction->requiredGearFor($user, $action);
                $missingGear = $performCityAction->missingGearFor($user, $action);
                $userLevel = $user->skillFor($action->skill_key)?->level ?? 1;
                $isHealing = $performCityAction->healthRestoredBy($action) > 0;

                [$unavailableLabel, $unavailableReason] = match (true) {
                    $cityActionRestriction !== null => [$user->recoveryRestriction() !== null ? 'Recovering' : 'Unavailable', $cityActionRestriction],
                    $userLevel < $action->min_level => ['Locked', "Needs {$action->skill?->display_name} level {$action->min_level}. You are level {$userLevel}."],
                    $missingGear !== [] => ['Needs gear', 'Wear '.$performCityAction->describeGear($missingGear).' first. Gear is not used up.'],
                    $missingItems !== [] => ['Missing items', 'You need '.$performCityAction->describeRequiredItems($missingItems).' more. '.collect($missingItems)->map(fn (array $missing): string => "{$missing['item']->name}: {$missing['owned']} of {$missing['quantity']} carried")->implode(', ').'.'],
                    $isHealing && $user->health >= (int) config('survival.maximum') => ['Not hurt', 'You are at full health, so there is nothing to patch up.'],
                    default => [null, null],
                };

                return [
                    'action' => $action,
                    'required_level' => $action->min_level,
                    'user_level' => $userLevel,
                    'required_items' => $requiredItems,
                    'has_required_items' => $missingItems === [],
                    'required_gear' => $requiredGear,
                    'reward_item_name' => $rewardItemNames->get(data_get($action->reward_profile, 'item_key')),
                    'enemies' => collect($enemiesBySkill->get($action->skill_key, []))
                        ->filter(fn (array $enemy): bool => $enemy['level'] <= max(1, $action->min_level) && $enemy['level'] >= $action->min_level - Enemy::LEVEL_BAND)
                        ->values()
                        ->all(),
                    'gear_speed_percent' => $user->equipmentBonusPercent('work_speed', $action->skill_key),
                    'available' => $unavailableReason === null,
                    'unavailable_label' => $unavailableLabel,
                    'unavailable_reason' => $unavailableReason,
                ];
            }),
            'scrip' => (int) $user->scrip,
            'alerts' => (new TrackPdaAlerts)->counts($user),
            'condition' => $this->conditionFor($user),
            'brain_scorcher' => $this->brainScorcherDataFor($user, $city, $canPerformCityActions),
            'library' => $this->libraryDataFor($user, $city, $canPerformCityActions),
            'quest_step_actions' => $this->questStepActionsFor($user, $city),
            'loadout' => $user->cosmeticLoadout,
            'weather' => $city?->weather,
            'local_event' => $this->localEventFor($city?->weather, $city?->trouble_chance_pct),
            'world_events' => $worldEvents = WorldEvent::affecting($city?->id),
            'kill_board' => app(FightBossContract::class)->boardFor($city, $user),
            'supply_drop' => $this->supplyDropFor($user, $worldEvents),
            'survivors_here' => app(FindSurvivorsHere::class)($user, $city),
            'hooks' => collect([
                ['key' => 'chat_send', 'route' => 'chat', 'label' => 'Open radio chat', 'description' => 'Check survivor chatter and faction rumors.'],
                ['key' => 'trade_create', 'route' => 'trade', 'label' => 'Review trade board', 'description' => 'Price out scavenged loot and swap supplies.'],
            ])->map(fn (array $hook): array => [
                ...$hook,
                'available' => $user->canPerformTask($hook['key']),
            ]),
        ];
    }

    /**
     * When a survivor who died can work and travel again, so the city menu can count it down.
     *
     * @return array{until_iso: string, until_human: string, remaining_seconds: int}|null
     */
    private function recoveryFor(User $user): ?array
    {
        if ($user->recoveryRestriction() === null) {
            return null;
        }

        return [
            'until_iso' => $user->recovering_until->toIso8601String(),
            'until_human' => $user->recovering_until->diffForHumans(),
            'remaining_seconds' => (int) max(0, now()->diffInSeconds($user->recovering_until, false)),
        ];
    }

    /**
     * What the survivor wears in each slot, the wearable gear in their pack, and what it all adds up to.
     *
     * @return array{slots: list<array{slot: EquipSlot, item: ?Item, durability: ?int}>, repairs: list<array{item: Item, durability: int, cost: int}>, repair_restriction: ?string, wearables: list<array{item: Item, owned: int, slots: list<EquipSlot>}>, effects: list<string>}
     */
    private function gearFor(User $user): array
    {
        $worn = $user->equipment->keyBy(fn (UserEquipment $equipment): string => $equipment->slot->value);

        $maintainGear = app(MaintainGear::class);
        $repairRestriction = app(TradeAtBazaar::class)->restriction($user);

        return [
            'slots' => array_map(fn (EquipSlot $slot): array => [
                'slot' => $slot,
                'item' => $worn->get($slot->value)?->item,
                'durability' => ($item = $worn->get($slot->value)?->item) === null ? null : $user->durabilityOf($item),
            ], EquipSlot::cases()),
            'repairs' => $user->gearConditions()->with('item')->where('durability', '<', 100)->get()
                ->filter(fn ($condition): bool => $condition->item !== null)
                ->map(fn ($condition): array => [
                    'item' => $condition->item,
                    'durability' => $condition->durability,
                    'cost' => $maintainGear->repairCost($user, $condition->item),
                ])
                ->sortBy('durability')
                ->values()
                ->all(),
            'repair_restriction' => $repairRestriction,
            'wearables' => $user->inventoryItems
                ->filter(fn (InventoryItem $inventoryItem): bool => $inventoryItem->item?->isWearable() === true && $inventoryItem->quantity > 0)
                ->sortBy(fn (InventoryItem $inventoryItem): string => $inventoryItem->item->name)
                ->map(fn (InventoryItem $inventoryItem): array => [
                    'item' => $inventoryItem->item,
                    'owned' => $inventoryItem->quantity,
                    'slots' => EquipSlot::fitting($inventoryItem->item),
                ])
                ->values()
                ->all(),
            'effects' => array_values(array_filter([
                ...$user->equipment
                    ->pluck('item')
                    ->filter(fn (?Item $item): bool => $item !== null && $item->work_speed_bonus_percent > 0 && $item->bonus_skill_key !== null)
                    ->groupBy('bonus_skill_key')
                    ->map(fn (Collection $items, string $skillKey): string => ($items->first()->bonusSkill?->display_name ?? str($skillKey)->headline()).' work '.$user->equipmentBonusPercent('work_speed', $skillKey).'% faster')
                    ->values()
                    ->all(),
                $user->heldWeapon() === null ? null : 'Fighting with your '.$user->heldWeapon()->name.' (attack +'.$user->heldWeapon()->attack_bonus.')',
                $user->equipmentBonusPercent('hunger_reduction') > 0 ? 'Hunger -'.$user->equipmentBonusPercent('hunger_reduction').'% while working' : null,
                $user->equipmentBonusPercent('fatigue_reduction') > 0 ? 'Fatigue -'.$user->equipmentBonusPercent('fatigue_reduction').'% while working' : null,
                $user->equipmentBonusPercent('healing_bonus') > 0 ? 'Healing +'.$user->equipmentBonusPercent('healing_bonus').'%' : null,
                $user->equipmentBonusPercent('radiation_protection') > 0 ? 'Radiation -'.$user->equipmentBonusPercent('radiation_protection').'%' : null,
            ])),
        ];
    }

    /**
     * The trade post bazaar: whether the survivor can use it, what it sells, and what it pays for their goods.
     *
     * @return array{restriction: ?string, scrip: int, barter_sell_bonus_percent: int, barter_buy_discount_percent: int, stock: list<array{item: Item, price: int}>, sellable: list<array{item: Item, owned: int, unit_price: int}>}
     */
    private function bazaarFor(User $user): array
    {
        $tradeAtBazaar = new TradeAtBazaar;
        $restriction = $tradeAtBazaar->restriction($user);

        return [
            'restriction' => $restriction,
            'scrip' => (int) $user->scrip,
            'barter_sell_bonus_percent' => $tradeAtBazaar->barterSellBonusPercent($user),
            'barter_buy_discount_percent' => $tradeAtBazaar->barterBuyDiscountPercent($user),
            'stock' => $restriction !== null ? [] : $tradeAtBazaar->stock($user->location?->city)->load('bonusSkill')
                ->map(fn (Item $item): array => ['item' => $item, 'price' => $tradeAtBazaar->buyPrice($user, $item)])
                ->all(),
            'sellable' => $restriction !== null ? [] : $user->inventoryItems
                ->filter(fn (InventoryItem $inventoryItem): bool => $inventoryItem->item?->isSellable() === true && $inventoryItem->quantity > 0)
                ->sortBy(fn (InventoryItem $inventoryItem): string => $inventoryItem->item->name)
                ->map(fn (InventoryItem $inventoryItem): array => [
                    'item' => $inventoryItem->item,
                    'owned' => $inventoryItem->quantity,
                    'unit_price' => $tradeAtBazaar->sellPrice($user, $inventoryItem->item, 1),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The trouble holding the survivor at the city's edge, with what each way out of it would take.
     *
     * @return array{name: string, description: string, skill_name: ?string, fighter_level: int, damage_min: int, damage_max: int, win_chance_percent: int, can_attack: bool, demand_value: int, barter_goods: list<array{item_id: int, name: string, rarity: string, owned: int, value: int}>, can_buy_in: bool, origin_city: ?string, can_run: bool, route_stops: list<string>}|null
     */
    private function troubleDataFor(User $user): ?array
    {
        $encounter = $user->troubleEncounter;

        if ($encounter === null) {
            return null;
        }

        $dealWithTrouble = app(DealWithTrouble::class);
        $troubleType = $encounter->troubleType;
        $barterGoods = $dealWithTrouble->barterGoodsFor($user);
        $canActHere = $user->canPerformTask('city_action_perform');
        $origin = $encounter->originCity;
        $queuedCityIds = $encounter->queuedCityIds();
        $queuedCityNames = City::query()->withTrashed()->whereKey($queuedCityIds)->pluck('city', 'id');

        return [
            'name' => $troubleType->name,
            'description' => $troubleType->description,
            'skill_name' => $troubleType->skill?->display_name,
            'fighter_level' => $troubleType->fighter_level,
            'damage_min' => $troubleType->damage_min,
            'damage_max' => $troubleType->damage_max,
            'win_chance_percent' => $dealWithTrouble->winChancePercent($user, $troubleType),
            'can_attack' => $user->canPerformTask('combat_initiate'),
            'demand_value' => $troubleType->demand_value,
            'barter_goods' => $barterGoods,
            'can_buy_in' => $canActHere && collect($barterGoods)->sum(fn (array $goods): int => $goods['value'] * $goods['owned']) >= $troubleType->demand_value,
            'origin_city' => $origin?->city,
            'can_run' => $canActHere && $origin !== null && ! $origin->trashed(),
            'route_stops' => array_values(array_map(fn (int $cityId): string => $queuedCityNames[$cityId] ?? 'Unknown city', $queuedCityIds)),
        ];
    }

    /**
     * Offerings the player can feed the Brain Scorcher, with the odds for every quantity
     * that still changes them, so the menu can show the odds as the player picks.
     *
     * @return array{available: bool, duration_seconds: int, offerings: array<int, array{item_id: int, name: string, rarity: string, owned: int, odds_by_quantity: array<int, array{jackpot: int, upgrade: int, same: int, downgrade: int, nothing: int}>}>}|null
     */
    private function brainScorcherDataFor(User $user, ?City $city, bool $canPerformCityActions): ?array
    {
        $feedBrainScorcher = new FeedBrainScorcher;

        if (! $feedBrainScorcher->isAvailableIn($city?->city)) {
            return null;
        }

        return [
            'available' => $canPerformCityActions,
            'duration_seconds' => (new CalculateWorkDuration)->forBrainScorcher($user),
            'offerings' => $user->inventoryItems
                ->filter(fn ($inventoryItem): bool => $inventoryItem->item !== null && $inventoryItem->quantity > 0)
                ->sortBy(fn ($inventoryItem) => $inventoryItem->item->name)
                ->map(fn ($inventoryItem): array => [
                    'item_id' => $inventoryItem->item->id,
                    'name' => $inventoryItem->item->name,
                    'rarity' => $inventoryItem->item->rarity->label(),
                    'owned' => $inventoryItem->quantity,
                    'odds_by_quantity' => collect(range(1, min($inventoryItem->quantity, FeedBrainScorcher::MAX_EFFECTIVE_QUANTITY)))
                        ->mapWithKeys(fn (int $quantity): array => [$quantity => $feedBrainScorcher->oddsFor($inventoryItem->item->rarity, $quantity)])
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The skills the library teaches and the goods the player can pay with, with the XP each one buys.
     *
     * @return array{available: bool, seconds_per_xp: int, max_xp: int, skills: list<array{skill_id: int, name: string, level: int}>, payments: list<array{item_id: int, name: string, rarity: string, owned: int, xp_per_item: int, max_quantity: int}>}|null
     */
    private function libraryDataFor(User $user, ?City $city, bool $canPerformCityActions): ?array
    {
        $studyAtLibrary = new StudyAtLibrary;

        if (! $studyAtLibrary->isAvailableIn($city?->city)) {
            return null;
        }

        return [
            'available' => $canPerformCityActions,
            'seconds_per_xp' => StudyAtLibrary::SECONDS_PER_XP,
            'max_xp' => StudyAtLibrary::MAX_XP_PER_LESSON,
            'skills' => Skill::query()
                ->orderBy('display_name')
                ->get()
                ->map(fn (Skill $skill): array => [
                    'skill_id' => $skill->id,
                    'name' => $skill->display_name,
                    'level' => $user->skillFor($skill->key)?->level ?? 1,
                ])
                ->all(),
            'payments' => $user->inventoryItems
                ->filter(fn ($inventoryItem): bool => $inventoryItem->item !== null && ! $inventoryItem->item->is_quest_item && $inventoryItem->quantity > 0)
                ->sortBy(fn ($inventoryItem) => $inventoryItem->item->name)
                ->map(fn ($inventoryItem): array => [
                    'item_id' => $inventoryItem->item->id,
                    'name' => $inventoryItem->item->name,
                    'rarity' => $inventoryItem->item->rarity->label(),
                    'owned' => $inventoryItem->quantity,
                    'xp_per_item' => $studyAtLibrary->experienceFor($inventoryItem->item, 1),
                    'max_quantity' => min($inventoryItem->quantity, $studyAtLibrary->maxQuantityPerLesson($inventoryItem->item)),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The survivor's health, hunger and fatigue, how much they slow work timers, and the food and medical items they carry.
     *
     * @return array{health: array{value: int, maximum: int, label: string, timer_increase_percent: int}, hunger: array{value: float, maximum: int, label: string, timer_increase_percent: int}, fatigue: array{value: float, maximum: int, label: string, timer_increase_percent: int}, timer_increase_percent: int, foods: list<array{item_id: int, name: string, image_url: string, owned: int, health_restored: int, hunger_restored: int, fatigue_restored: int}>, medical_items: list<array{item_id: int, name: string, image_url: string, owned: int, health_restored: int}>}
     */
    private function conditionFor(User $user): array
    {
        $trackSurvivalNeeds = new TrackSurvivalNeeds;

        return [
            'health' => $trackSurvivalNeeds->condition($user, 'health'),
            'hunger' => $trackSurvivalNeeds->condition($user, 'hunger'),
            'fatigue' => $trackSurvivalNeeds->condition($user, 'fatigue'),
            'timer_increase_percent' => $trackSurvivalNeeds->timerIncreasePercent($user),
            'foods' => $user->inventoryItems
                ->filter(fn ($inventoryItem): bool => $inventoryItem->item?->isFood() === true && $inventoryItem->quantity > 0)
                ->sortByDesc(fn ($inventoryItem): int => $inventoryItem->item->health_restored + $inventoryItem->item->hunger_restored + $inventoryItem->item->fatigue_restored)
                ->map(fn ($inventoryItem): array => [
                    'item_id' => $inventoryItem->item->id,
                    'name' => $inventoryItem->item->name,
                    'image_url' => $inventoryItem->item->imageUrl(),
                    'owned' => $inventoryItem->quantity,
                    'health_restored' => $inventoryItem->item->health_restored,
                    'hunger_restored' => $inventoryItem->item->hunger_restored,
                    'fatigue_restored' => $inventoryItem->item->fatigue_restored,
                ])
                ->values()
                ->all(),
            'medical_items' => $user->inventoryItems
                ->filter(fn ($inventoryItem): bool => $inventoryItem->item?->isMedical() === true && $inventoryItem->quantity > 0)
                ->sortByDesc(fn ($inventoryItem): int => $inventoryItem->item->health_restored)
                ->map(fn ($inventoryItem): array => [
                    'item_id' => $inventoryItem->item->id,
                    'name' => $inventoryItem->item->name,
                    'image_url' => $inventoryItem->item->imageUrl(),
                    'owned' => $inventoryItem->quantity,
                    'health_restored' => $inventoryItem->item->health_restored,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * A supply drop in the survivor's city they haven't searched yet, with whether they can search it now.
     *
     * @param  Collection<int, WorldEvent>  $worldEvents
     * @return array{event: WorldEvent, available: bool}|null
     */
    private function supplyDropFor(User $user, Collection $worldEvents): ?array
    {
        $searchSupplyDrop = app(SearchSupplyDrop::class);
        $drop = $worldEvents->first(fn (WorldEvent $event): bool => $event->type === WorldEventType::SupplyDrop && ! $searchSupplyDrop->hasSearched($user, $event));

        return $drop === null ? null : ['event' => $drop, 'available' => $user->cityActionRestriction() === null];
    }

    /**
     * Every achievement in list order, with when the survivor unlocked it (null while locked).
     *
     * @return Collection<int, array{key: string, name: string, description: string, category: string, title: ?string, is_hidden: bool, unlocked_at: ?CarbonInterface}>
     */
    private function achievementsFor(User $user): Collection
    {
        $unlockedAt = $user->achievements()->pluck('achievement_user.unlocked_at', 'achievements.id');
        $categoryOrder = array_flip(array_keys(Achievement::CATEGORIES));

        return Achievement::query()
            ->orderBy('sort_order')
            ->get()
            ->sortBy(fn (Achievement $achievement): int => $categoryOrder[$achievement->category] ?? 99, SORT_NUMERIC)
            ->map(fn (Achievement $achievement): array => [
                'key' => $achievement->key,
                'name' => $achievement->name,
                'description' => $achievement->description,
                'category' => $achievement->category,
                'title' => $achievement->title,
                'is_hidden' => $achievement->is_hidden,
                'unlocked_at' => isset($unlockedAt[$achievement->id]) ? Carbon::parse($unlockedAt[$achievement->id]) : null,
            ])
            ->values();
    }

    private function localEventFor(?Weather $weather, ?int $troubleChance): string
    {
        if ($weather === null || $troubleChance === null) {
            return 'No scout report available.';
        }

        return match (true) {
            $weather === Weather::Storm => 'A storm is tearing through the district; loose loot will not survive the trip back.',
            $troubleChance >= 70 => 'Hostile movement reported in nearby districts.',
            $weather === Weather::Rain => 'Heavy rain is soaking the route and slowing travel.',
            $troubleChance >= 45 => 'Tension is rising; keep your pack tight and your exits clear.',
            default => 'Scouts report a steady window for salvage and movement.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function activeWorkData(User $user, UserWork $activeWork): array
    {
        $skillProgress = $activeWork->skill_key === null ? null : $user->skillFor($activeWork->skill_key);
        $currentLevel = $skillProgress?->level ?? 1;
        $nextLevelXp = UserSkill::experienceForLevel($currentLevel);
        $currentXp = $skillProgress?->xp ?? 0;
        $title = match (true) {
            $activeWork->isCityAction() => 'Working on '.($activeWork->cityAction?->label ?? 'city action'),
            $activeWork->isBrainScorcher() => 'Feeding the Brain Scorcher',
            $activeWork->isLesson() => 'Studying '.($activeWork->skill?->display_name ?? 'a skill').' at the library',
            $activeWork->is_retreat => 'Running from '.($activeWork->originCity?->city ?? 'trouble').' back to '.($activeWork->destinationCity?->city ?? 'safety'),
            default => 'Traveling from '.($activeWork->originCity?->city ?? 'your current city').' to '.($activeWork->destinationCity?->city ?? 'your destination'),
        };

        return [
            'type' => $activeWork->work_type,
            'is_retreat' => $activeWork->is_retreat,
            'title' => $title,
            'image_url' => asset($activeWork->sceneImagePath()),
            'description' => match (true) {
                $activeWork->isCityAction() => $activeWork->cityAction?->description ?? 'This work repeats until you stop it.',
                $activeWork->is_retreat => 'You turned tail on the trouble. There is no turning back until you reach safety.',
                $activeWork->isLesson() => 'The librarian is teaching you. You pay '.$activeWork->offered_quantity.'x '.($activeWork->offeredItem?->name ?? 'goods').' when the lesson ends, so keep it in your pack. Cancel to keep your items and learn nothing.',
                $activeWork->isBrainScorcher() => 'The machine is chewing on your '.$activeWork->offered_quantity.'x '.($activeWork->offeredItem?->name ?? 'offering').'. Keep it in your pack until the timer ends, or cancel to take it back.',
                $activeWork->queuedCityIds() !== [] => 'Movement is locked in until you arrive or cancel the route. Each later leg sets off on its own as soon as you reach a stop.',
                default => 'Movement is locked in until you arrive or cancel the route.',
            },
            'duration_seconds' => $activeWork->duration_seconds,
            'cycles_completed' => $activeWork->cycles_completed,
            'xp_earned' => $activeWork->xp_earned,
            'last_cycle_summary' => $activeWork->last_cycle_summary,
            'loop_ends_at_human' => $activeWork->isCityAction()
                ? $activeWork->created_at->addHours(AdvanceWorkLoop::MAX_LOOP_HOURS)->diffForHumans()
                : null,
            'weather' => $activeWork->weather,
            'available_at_iso' => $activeWork->available_at->toIso8601String(),
            'available_at_human' => $activeWork->available_at->diffForHumans(),
            'remaining_seconds' => max(0, now()->diffInSeconds($activeWork->available_at, false)),
            'skill_name' => $activeWork->skill?->display_name,
            'skill_level' => $skillProgress?->level,
            'skill_xp' => $currentXp,
            'skill_next_level_xp' => $activeWork->skill_key === null ? null : $nextLevelXp,
            'skill_progress_percent' => $activeWork->skill_key === null
                ? null
                : (int) min(100, round(($currentXp / max(1, $nextLevelXp)) * 100)),
            'skill_xp_remaining' => $activeWork->skill_key === null ? null : max(0, $nextLevelXp - $currentXp),
            'from_city' => $activeWork->originCity?->city,
            'to_city' => $activeWork->destinationCity?->city,
            'route_stops' => $this->queuedStopNamesFor($activeWork),
            'queued_action' => $activeWork->nextCityAction === null ? null : [
                'id' => $activeWork->nextCityAction->id,
                'label' => $activeWork->nextCityAction->label,
            ],
            'can_queue' => ($activeWork->isCityAction() || $activeWork->isTravel()) && ! $activeWork->is_retreat,
            'queueable_actions' => $activeWork->isTravel() && ! $activeWork->is_retreat
                ? CityAction::query()
                    ->where('city_id', app(QueueNextAction::class)->cityTheQueueStartsIn($activeWork))
                    ->orderBy('label')
                    ->get(['id', 'label'])
                    ->map(fn (CityAction $action): array => ['id' => $action->id, 'label' => $action->label])
                    ->all()
                : [],
            'enemy' => $activeWork->enemy === null ? null : [
                'name' => $activeWork->enemy->name,
                'description' => $activeWork->enemy->description,
                'health' => $activeWork->enemy_health ?? $activeWork->enemy->health,
                'maximum' => $activeWork->bossContract?->max_health ?? $activeWork->enemy->health,
                'is_boss' => $activeWork->boss_contract_id !== null,
                ...app(FightEnemy::class)->odds($user, $activeWork->enemy),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function queuedStopNamesFor(UserWork $activeWork): array
    {
        $queuedCityIds = $activeWork->queuedCityIds();

        if ($queuedCityIds === []) {
            return [];
        }

        $names = City::query()->withTrashed()->whereKey($queuedCityIds)->pluck('city', 'id');

        return array_values(array_map(fn (int $cityId): string => $names[$cityId] ?? 'Unknown city', $queuedCityIds));
    }

    /**
     * Job steps the survivor can hand in right here: in this city, with any required work done and the items carried.
     *
     * @return Collection<int, array{step: QuestStep, user_quest_id: int, quest_name: string, requirements: array<int, array{item: ?Item, quantity: int}>}>
     */
    public function questStepActionsFor(User $user, ?City $city): Collection
    {
        if ($city === null || $user->isHeldByTrouble()) {
            return collect();
        }

        return $user->userQuests
            ->where('status', 'active')
            ->flatMap(function (UserQuest $userQuest) use ($user, $city): array {
                $step = $userQuest->quest->steps->get($userQuest->current_step_index);

                if ($step === null || $step->city_id !== $city->id) {
                    return [];
                }

                $actionProgress = $this->actionProgressFor($userQuest, $step);

                if ($actionProgress !== null && $actionProgress['progress'] < $actionProgress['count']) {
                    return [];
                }

                $requirements = $this->requirementsFor($userQuest, $step);

                $hasAllItems = collect($requirements)->every(
                    fn (array $requirement): bool => $user->inventoryItems->contains(
                        fn ($i) => $i->item_id === $requirement['item']?->id
                            && $i->quantity >= $requirement['quantity'],
                    ),
                );

                if (! $hasAllItems) {
                    return [];
                }

                return [[
                    'step' => $step,
                    'user_quest_id' => $userQuest->id,
                    'quest_name' => $userQuest->quest->name,
                    'requirements' => $requirements,
                ]];
            })
            ->values();
    }

    /**
     * @return array<int, array{item: ?Item, quantity: int}>
     */
    private function requirementsFor(UserQuest $userQuest, QuestStep $step): array
    {
        $requirements = (new InteractWithQuestStep)->resolveRequirements($userQuest, $step, $userQuest->current_step_index);

        $itemIds = array_filter(array_column($requirements, 'required_item_id'));
        $items = $itemIds === [] ? collect() : Item::query()->whereIn('id', $itemIds)->get()->keyBy('id');

        return array_map(fn (array $requirement): array => [
            'item' => $items->get($requirement['required_item_id']),
            'quantity' => $requirement['required_item_quantity'],
        ], $requirements);
    }

    /**
     * @return array{action: ?CityAction, progress: int, count: int}|null
     */
    private function actionProgressFor(UserQuest $userQuest, QuestStep $step): ?array
    {
        if ($step->required_city_action_id === null) {
            return null;
        }

        return [
            'action' => $step->requiredCityAction,
            'progress' => $userQuest->step_action_progress,
            'count' => (int) $step->required_action_count,
        ];
    }

    /**
     * Story chapters the survivor can start now: not yet taken, and either the first chapter or one whose earlier chapter is done.
     *
     * @return Collection<int, Quest>
     */
    public function availableStoryQuests(User $user): Collection
    {
        $activeOrCompletedQuestIds = $user->userQuests
            ->whereIn('status', ['active', 'completed'])
            ->pluck('quest_id')
            ->all();

        $completedStoryQuestIds = $user->userQuests
            ->where('status', 'completed')
            ->filter(fn (UserQuest $uq) => $uq->quest?->quest_type === 'story')
            ->pluck('quest_id')
            ->all();

        return Quest::query()
            ->where('is_active', true)
            ->where('quest_type', 'story')
            ->whereNotIn('id', $activeOrCompletedQuestIds)
            ->where(function ($q) use ($completedStoryQuestIds): void {
                $q->whereNull('prerequisite_quest_id')
                    ->orWhereIn('prerequisite_quest_id', $completedStoryQuestIds);
            })
            ->orderBy('sequence_order')
            ->get();
    }

    /**
     * @return array{available: array<int, array{quest: Quest, type: string, completion_count: ?int, userQuest: ?UserQuest}>, active: array<int, array{userQuest: UserQuest, quest: Quest, current_step: ?QuestStep, requirements: array<int, array{item: ?Item, quantity: int}>, action_progress: ?array{action: ?CityAction, progress: int, count: int}}>, completed: array<int, UserQuest>}
     */
    private function jobsDataFor(User $user): array
    {
        $availableStoryQuests = $this->availableStoryQuests($user)
            ->map(fn (Quest $quest): array => [
                'quest' => $quest,
                'type' => 'story',
                'completion_count' => null,
                'userQuest' => null,
            ]);

        // Jobs the player has never taken, repeatable or not. Repeatable jobs they
        // have taken before come back below with their run count.
        $availableNewJobs = Quest::query()
            ->where('is_active', true)
            ->where('quest_type', 'job')
            ->whereNotIn('id', $user->userQuests->pluck('quest_id')->all())
            ->orderBy('name')
            ->get()
            ->map(fn (Quest $quest): array => [
                'quest' => $quest,
                'type' => 'job',
                'completion_count' => null,
                'userQuest' => null,
            ]);

        // Repeatable jobs ready to run again
        $availableRepeatableJobs = $user->userQuests
            ->where('status', 'repeatable')
            ->map(fn (UserQuest $uq): array => [
                'quest' => $uq->quest,
                'type' => 'repeatable_job',
                'completion_count' => $uq->completion_count,
                'userQuest' => $uq,
            ])
            ->values();

        $available = $availableStoryQuests
            ->concat($availableNewJobs)
            ->concat($availableRepeatableJobs)
            ->values()
            ->all();

        $active = $user->userQuests
            ->where('status', 'active')
            ->map(function (UserQuest $uq): array {
                $currentStep = $uq->quest->steps->get($uq->current_step_index);

                return [
                    'userQuest' => $uq,
                    'quest' => $uq->quest,
                    'current_step' => $currentStep,
                    'requirements' => $currentStep === null ? [] : $this->requirementsFor($uq, $currentStep),
                    'action_progress' => $currentStep === null ? null : $this->actionProgressFor($uq, $currentStep),
                ];
            })
            ->values()
            ->all();

        $completed = $user->userQuests
            ->where('status', 'completed')
            ->sortByDesc('completed_at')
            ->values()
            ->all();

        return compact('available', 'active', 'completed');
    }
}
