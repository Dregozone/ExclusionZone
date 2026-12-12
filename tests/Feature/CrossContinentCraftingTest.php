<?php

use App\Actions\Game\PerformCityAction;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\Quest;
use App\Models\TroubleType;
use App\Models\User;
use Illuminate\Support\Lottery;

/**
 * Each chain's recipes, ending with the step that makes the finished item or unlocks the action.
 */
const CRAFTING_CHAINS = [
    'advanced medkit' => ['advanced_medkit_assembly'],
    'plated armour' => ['plated_armour_forging'],
    'lamp oil for the Pripyat catacombs' => ['lamp_oil_rendering', 'lamplit_catacomb_search'],
    'thermal bodysuit' => ['thermal_bodysuit_tailoring'],
    'smart rifle' => ['smart_rifle_assembly'],
    'rad-scanner helm' => ['gold_contact_etching', 'rad_scanner_calibration'],
    "surgeon's harness" => ['surgeons_harness_stitching'],
    'expedition rations' => ['expedition_ration_packing'],
];

function crossContinentCraftingMigration(): object
{
    return require collect(glob(database_path('migrations/*_seed_cross_continent_crafting_chains.php')))->sole();
}

/**
 * Every continent a survivor can get each item on without trading: bazaar stock (every continent),
 * enemy loot, trouble loot, quest rewards, and the output and rare drop of every action whose
 * required items and gear can themselves be obtained, repeated until nothing new turns up.
 *
 * @return array<string, list<string>>
 */
function continentsWhereItemsAreObtainable(): array
{
    $sources = [];
    $add = function (?string $itemKey, string $continent) use (&$sources): void {
        if ($itemKey !== null && ! in_array($continent, $sources[$itemKey] ?? [], true)) {
            $sources[$itemKey][] = $continent;
        }
    };

    foreach (config('shop.stock') as $itemKey) {
        $add($itemKey, '*');
    }

    foreach (Enemy::query()->with('city.country')->get() as $enemy) {
        foreach ($enemy->lootTable() as $loot) {
            $add($loot['item_key'], $enemy->city->country->continent);
        }
    }

    foreach (TroubleType::query()->get() as $troubleType) {
        $add(Item::query()->whereKey($troubleType->loot_item_id)->value('key'), (string) ($troubleType->continent ?? '*'));
    }

    foreach (Quest::query()->where('is_active', true)->whereNotNull('reward_item_id')->get() as $quest) {
        $add(Item::query()->whereKey($quest->reward_item_id)->value('key'), '*');
    }

    $actions = CityAction::query()->with('city.country')->get();

    do {
        $before = json_encode($sources);

        foreach ($actions as $action) {
            $needs = [...array_column($action->required_items ?? [], 'item_key'), ...($action->required_gear ?? [])];

            if (collect($needs)->every(fn (string $itemKey): bool => isset($sources[$itemKey]))) {
                $add(data_get($action->reward_profile, 'item_key'), $action->city->country->continent);
                $add(data_get($action->reward_profile, 'rare_drop.item_key'), $action->city->country->continent);
            }
        }
    } while (json_encode($sources) !== $before);

    return $sources;
}

test('every crafting chain can be completed from obtainable items', function () {
    $obtainable = continentsWhereItemsAreObtainable();

    foreach (CRAFTING_CHAINS as $chain => $actionKeys) {
        foreach ($actionKeys as $actionKey) {
            $action = CityAction::query()->where('action_key', $actionKey)->first();

            expect($action)->not->toBeNull("The {$chain} chain is missing {$actionKey}.");

            foreach ([...array_column($action->required_items ?? [], 'item_key'), ...($action->required_gear ?? [])] as $itemKey) {
                expect(isset($obtainable[$itemKey]))->toBeTrue("{$actionKey} needs {$itemKey}, which can't be obtained.");
            }

            expect($obtainable)->toHaveKey(data_get($action->reward_profile, 'item_key'));
        }
    }
});

test('every crafting chain needs a material from another continent', function () {
    $obtainable = continentsWhereItemsAreObtainable();

    foreach (CRAFTING_CHAINS as $chain => $actionKeys) {
        $needsTravel = collect($actionKeys)->contains(function (string $actionKey) use ($obtainable): bool {
            $action = CityAction::query()->with('city.country')->where('action_key', $actionKey)->firstOrFail();

            return collect($action->required_items)->contains(fn (array $requiredItem): bool => array_intersect($obtainable[$requiredItem['item_key']], [$action->city->country->continent, '*']) === []);
        });

        expect($needsTravel)->toBeTrue("The {$chain} chain can be finished on one continent.");
    }
});

test('the finished goods beat anything a single region makes', function (string $itemKey, string $stat) {
    $finishedGoods = ['advanced_medkit', 'plated_armour', 'thermal_bodysuit', 'smart_rifle', 'rad_scanner_helm', 'surgeons_harness', 'expedition_rations'];
    $bestElsewhere = Item::query()->whereNotIn('key', $finishedGoods)->max($stat);

    expect(Item::query()->where('key', $itemKey)->value($stat))->toBeGreaterThan($bestElsewhere);
})->with([
    ['advanced_medkit', 'health_restored'],
    ['plated_armour', 'defence_bonus'],
    ['smart_rifle', 'attack_bonus'],
    ['rad_scanner_helm', 'radiation_protection_percent'],
    ['surgeons_harness', 'healing_bonus_percent'],
    ['expedition_rations', 'hunger_restored'],
]);

test('lamp oil made in Sapporo opens the Pripyat catacombs and is used up there', function () {
    Lottery::alwaysLose();
    $user = User::factory()->create();
    $user->skills()->whereRelation('skill', 'key', 'survival')->update(['level' => 8]);
    $user->skills()->whereRelation('skill', 'key', 'scavenging')->update(['level' => 20]);

    foreach (['barrel_fish_oil' => 1, 'fuel_cells' => 2] as $itemKey => $quantity) {
        $user->inventoryItems()->create(['item_id' => Item::query()->where('key', $itemKey)->value('id'), 'quantity' => $quantity]);
    }

    $moveTo = function (string $cityName) use ($user): void {
        $city = City::query()->where('city', $cityName)->firstOrFail();
        $user->location()->update(['city_id' => $city->id, 'country_id' => $city->country_id]);
    };
    $carried = fn (string $itemKey): ?int => $user->inventoryItems()->whereRelation('item', 'key', $itemKey)->value('quantity');

    $moveTo('Sapporo');
    app(PerformCityAction::class)($user->fresh(), CityAction::query()->where('action_key', 'lamp_oil_rendering')->firstOrFail());

    expect($carried('lamp_oil'))->toBe(2)
        ->and($carried('barrel_fish_oil'))->toBeNull()
        ->and($carried('fuel_cells'))->toBeNull();

    $moveTo('Pripyat');
    $gasMask = Item::query()->where('key', 'gas_mask')->firstOrFail();
    $user->equipment()->create(['item_id' => $gasMask->id, 'slot' => $gasMask->equip_slot]);
    app(PerformCityAction::class)($user->fresh(), CityAction::query()->where('action_key', 'lamplit_catacomb_search')->firstOrFail());

    expect($carried('lamp_oil'))->toBe(1)
        ->and($carried('rare_components'))->toBe(2);
});

test('the manual item page shows where a chain part comes from and what it makes', function () {
    $this->get(route('manual.item', 'gold_contact_circuit'))
        ->assertOk()
        ->assertSee('Gold-contact etching')
        ->assertSee('Rad-scanner calibration');
});

test('the crafting chain seed can run again without duplicating anything and rolls back cleanly', function () {
    $counts = fn (): array => [CityAction::query()->count(), Item::query()->count()];
    $before = $counts();

    crossContinentCraftingMigration()->up();
    expect($counts())->toBe($before);

    crossContinentCraftingMigration()->down();
    expect(CityAction::query()->whereIn('action_key', collect(CRAFTING_CHAINS)->flatten())->count())->toBe(0);

    crossContinentCraftingMigration()->up();
    expect($counts())->toBe($before);
});
