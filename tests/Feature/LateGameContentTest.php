<?php

use App\Actions\Game\FightEnemy;
use App\Actions\Game\MeetTroubleOnArrival;
use App\Actions\Game\PerformCityAction;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\Skill;
use App\Models\TroubleType;
use App\Models\User;
use App\Weather;
use Illuminate\Support\Lottery;

const LATE_GAME_ACTIONS = [
    'cooling_pond_survey', 'reactor_core_descent', 'hound_pack_culling', 'core_hall_purge',
    'secure_sector_infiltration', 'shinjuku_black_lab', 'tower_security_sweep', 'drone_grid_takedown',
    'foundry_restart', 'gang_territory_raids', 'overpass_sniper_duels', 'armoured_rig_building',
    'river_pirate_patrol', 'deep_jungle_hunting', 'jaguar_stalking', 'lost_canopy_expedition',
    'deep_mine_shafts', 'deepest_seam', 'shaft_head_assault', 'flooded_shaft_hunt',
];

const LATE_GAME_ENEMIES = [
    'river_pirate', 'glowing_hound', 'corporate_enforcer', 'foundry_brute', 'jaguar',
    'warlord_guard', 'gang_lieutenant', 'reactor_revenant', 'drone_swarm', 'shaft_abomination',
];

const LATE_GAME_TROUBLE = ['outback_raiders', 'yakuza_toll', 'river_cartel', 'motor_city_gang', 'mine_syndicate', 'stalker_ambush'];

function lateGameSeedMigration(): object
{
    return require collect(glob(database_path('migrations/*_seed_late_game_content.php')))->sole();
}

test('every new action is reachable: its skill, required items, gear, reward and rare drop all exist', function () {
    $actions = CityAction::query()->whereIn('action_key', LATE_GAME_ACTIONS)->get();
    $itemKeys = Item::query()->pluck('key')->all();
    $skillKeys = Skill::query()->pluck('key')->all();

    expect($actions)->toHaveCount(count(LATE_GAME_ACTIONS));

    foreach ($actions as $action) {
        expect($skillKeys)->toContain($action->skill_key)
            ->and($itemKeys)->toContain(data_get($action->reward_profile, 'item_key'));

        foreach ($action->required_items ?? [] as $requiredItem) {
            expect($itemKeys)->toContain($requiredItem['item_key']);
        }

        foreach ($action->required_gear ?? [] as $gearKey) {
            expect(Item::query()->where('key', $gearKey)->firstOrFail()->isWearable())->toBeTrue("{$action->action_key} needs {$gearKey}, which can't be worn.");
        }

        if (data_get($action->reward_profile, 'rare_drop') !== null) {
            expect($itemKeys)->toContain(data_get($action->reward_profile, 'rare_drop.item_key'));
        }
    }
});

test('each speciality city has veteran and expert work', function (string $cityName) {
    $actions = CityAction::query()->whereRelation('city', 'city', $cityName)->get();

    expect($actions->whereBetween('min_level', [25, 49]))->not->toBeEmpty()
        ->and($actions->where('min_level', '>=', 50))->not->toBeEmpty();
})->with(['Pripyat', 'Tokyo', 'Detroit', 'Manaus', 'Johannesburg']);

test('every enemy has a loot table of real items and the new ones can be met in some combat action', function () {
    $itemKeys = Item::query()->pluck('key')->all();
    $fightEnemy = app(FightEnemy::class);

    foreach (Enemy::query()->get() as $enemy) {
        expect($enemy->lootTable())->not->toBeEmpty("{$enemy->key} has no loot.");

        foreach ($enemy->lootTable() as $loot) {
            expect($itemKeys)->toContain($loot['item_key']);
        }
    }

    foreach (Enemy::query()->whereIn('key', LATE_GAME_ENEMIES)->get() as $enemy) {
        $reachable = CityAction::query()
            ->where('city_id', $enemy->city_id)
            ->where('skill_key', $enemy->skill_key)
            ->get()
            ->contains(fn (CityAction $action): bool => collect(range(1, 30))->contains(fn (): bool => $fightEnemy->chooseEnemy($action)?->is($enemy) === true));

        expect($reachable)->toBeTrue("{$enemy->key} is not met in any combat action.");
    }

    expect(Enemy::query()->whereIn('key', LATE_GAME_ENEMIES)->count())->toBe(10)
        ->and(Enemy::query()->whereIn('key', LATE_GAME_ENEMIES)->min('level'))->toBeGreaterThanOrEqual(10)
        ->and(Enemy::query()->whereIn('key', LATE_GAME_ENEMIES)->max('level'))->toBeLessThanOrEqual(60);
});

test('beginner combat actions never meet late-game enemies', function () {
    $fightEnemy = app(FightEnemy::class);
    $gangFights = CityAction::query()->where('action_key', 'gang_territory_fights')->firstOrFail();

    foreach (range(1, 30) as $roll) {
        expect($fightEnemy->chooseEnemy($gangFights)->level)->toBeLessThanOrEqual($gangFights->min_level);
    }
});

test('regional trouble only waits on its own continent at cities dangerous enough for it', function () {
    $meetTrouble = app(MeetTroubleOnArrival::class);
    $tokyo = City::query()->where('city', 'Tokyo')->firstOrFail();
    $tokyo->update(['trouble_chance_pct' => 28]);
    $tokyoTrouble = $meetTrouble->troubleTypesFor($tokyo->fresh())->pluck('key');

    expect($tokyoTrouble)->toContain('yakuza_toll', 'feral_dog_pack')
        ->not->toContain('river_cartel')
        ->not->toContain('stalker_ambush');

    $tokyo->update(['trouble_chance_pct' => 10]);
    expect($meetTrouble->troubleTypesFor($tokyo->fresh())->pluck('key'))->not->toContain('yakuza_toll');

    expect(TroubleType::query()->whereIn('key', LATE_GAME_TROUBLE)->distinct()->count('continent'))->toBe(6);
});

test('a late-game action can turn up its rare drop', function () {
    Lottery::alwaysWin();
    $user = User::factory()->create();
    $johannesburg = City::query()->where('city', 'Johannesburg')->firstOrFail();
    $johannesburg->update(['weather' => Weather::Clear]);
    $user->location()->update(['city_id' => $johannesburg->id, 'country_id' => $johannesburg->country_id]);
    $user->skills()->whereRelation('skill', 'key', 'engineering')->update(['level' => 30]);
    $hardHat = Item::query()->where('key', 'hard_hat')->firstOrFail();
    $user->equipment()->create(['item_id' => $hardHat->id, 'slot' => $hardHat->equip_slot]);

    $reward = app(PerformCityAction::class)($user->fresh(), CityAction::query()->where('action_key', 'deep_mine_shafts')->firstOrFail());

    expect($reward['rare_drop_name'])->toBe('Uncut Diamond')
        ->and($user->inventoryItems()->whereRelation('item', 'key', 'uncut_diamond')->value('quantity'))->toBe(1);
});

test('the content seed can run again without duplicating anything and rolls back cleanly', function () {
    $counts = fn (): array => [CityAction::query()->count(), Enemy::query()->count(), TroubleType::query()->count(), Item::query()->count()];
    $before = $counts();

    lateGameSeedMigration()->up();
    expect($counts())->toBe($before);

    lateGameSeedMigration()->down();
    expect(CityAction::query()->whereIn('action_key', LATE_GAME_ACTIONS)->count())->toBe(0)
        ->and(Enemy::query()->whereIn('key', LATE_GAME_ENEMIES)->count())->toBe(0)
        ->and(TroubleType::query()->whereIn('key', LATE_GAME_TROUBLE)->count())->toBe(0);

    lateGameSeedMigration()->up();
    expect($counts())->toBe($before);
});

test('the manual shows the new content', function () {
    $this->get(route('manual.location', 'pripyat'))
        ->assertOk()
        ->assertSee('Reactor core descent')
        ->assertSee('data-test="manual-rare-drop"', false)
        ->assertSee('Reactor Revenant');

    $this->get(route('manual.item', 'uncut_diamond'))->assertOk()->assertSee('Deep-Shaft Abomination');
    $this->get(route('manual.skill', 'hunting'))->assertOk()->assertSee('Deep-jungle hunting');
});

test('every new item has its own picture', function () {
    foreach (['graphite_core_sample', 'reactor_fuel_shard', 'encrypted_drive', 'prototype_chip', 'foundry_steel', 'gang_ledger', 'jaguar_pelt', 'orchid_extract', 'gold_ore', 'uncut_diamond'] as $key) {
        expect(Item::query()->where('key', $key)->firstOrFail()->imageUrl())->toEndWith("images/items/{$key}.jpg");
    }
});
