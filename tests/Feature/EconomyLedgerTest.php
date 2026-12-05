<?php

use App\Actions\Game\MaintainGear;
use App\Actions\Game\RecordScripChange;
use App\ActivityType;
use App\EquipSlot;
use App\Models\ActivityEvent;
use App\Models\City;
use App\Models\CityAction;
use App\Models\GearCondition;
use App\Models\Item;
use App\Models\ScripTransaction;
use App\Models\User;
use App\ScripSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

function economySurvivorAt(string $cityName, array $attributes = []): User
{
    $city = City::query()->where('city', $cityName)->firstOrFail();
    $user = User::factory()->create($attributes);
    $user->location()->update(['city_id' => $city->id, 'country_id' => $city->country_id]);

    return $user->fresh();
}

function ledgerTotal(User $user): int
{
    return (int) ScripTransaction::query()->where('user_id', $user->id)->sum('amount');
}

test('the ledger records every scrip change and always adds up to what the survivor holds', function () {
    $user = economySurvivorAt('Warsaw', ['scrip' => 100]);
    $scrap = Item::query()->where('key', 'scrap_metal')->firstOrFail();
    $user->inventoryItems()->create(['item_id' => $scrap->id, 'quantity' => 4]);

    expect(ledgerTotal($user))->toBe(100);

    $this->actingAs($user)->post(route('bazaar.sell'), ['item_id' => $scrap->id, 'quantity' => 4])->assertRedirect();
    $rations = Item::query()->where('key', 'sealed_rations')->firstOrFail();
    $this->post(route('bazaar.buy'), ['item_id' => $rations->id, 'quantity' => 1])->assertRedirect();

    $user->refresh();
    expect(ledgerTotal($user))->toBe($user->scrip)
        ->and(ScripTransaction::query()->where('user_id', $user->id)->pluck('source')->map->value->all())
        ->toBe(['starting_scrip', 'bazaar_sale', 'bazaar_purchase'])
        ->and(ScripTransaction::query()->where('source', ScripSource::BazaarSale)->value('item_id'))->toBe($scrap->id);
});

test('no game code changes scrip without going through the ledger', function () {
    $offenders = collect(File::allFiles(app_path()))
        ->reject(fn (SplFileInfo $file): bool => str_ends_with($file->getPathname(), 'RecordScripChange.php'))
        ->filter(fn (SplFileInfo $file): bool => preg_match("/(increment|decrement)\\('scrip'|(forceFill|update|fill)\\(\\[[^\\]]*'scrip'\\s*=>/s", file_get_contents($file->getPathname())) === 1)
        ->map(fn (SplFileInfo $file): string => $file->getFilename())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('worn gear loses durability each paid cycle, stops working when broken, and is repaired at a trade post', function () {
    config(['shop.gear_wear_per_cycle' => 60, 'shop.repair_cost_percent' => 50]);
    $user = economySurvivorAt('Warsaw', ['scrip' => 100]);
    $boots = Item::query()->where('key', 'trail_boots')->firstOrFail();
    $user->equipment()->create(['item_id' => $boots->id, 'slot' => EquipSlot::Feet]);
    $maintainGear = app(MaintainGear::class);

    expect($maintainGear->wearAfterCycle($user->fresh()))->toBe([])
        ->and($user->fresh()->durabilityOf($boots))->toBe(40)
        ->and($user->fresh()->wornItems()->pluck('key'))->toContain('trail_boots');

    expect($maintainGear->wearAfterCycle($user->fresh()))->toBe(['Trail Boots'])
        ->and($user->fresh()->durabilityOf($boots))->toBe(0)
        ->and($user->fresh()->wornItems()->pluck('key'))->not->toContain('trail_boots');

    $cost = (int) max(1, ceil($boots->base_price * 0.5));
    expect($maintainGear->repairCost($user->fresh(), $boots))->toBe($cost);

    $this->actingAs($user)->post(route('gear.repair'), ['item_id' => $boots->id])->assertSessionHas('status');

    expect($user->fresh()->durabilityOf($boots))->toBe(100)
        ->and($user->fresh()->scrip)->toBe(100 - $cost)
        ->and(ScripTransaction::query()->where('source', ScripSource::GearRepair)->value('amount'))->toBe(-$cost)
        ->and(ledgerTotal($user))->toBe($user->fresh()->scrip);
});

test('repairs need a trade post, worn gear and enough scrip', function () {
    $boots = Item::query()->where('key', 'trail_boots')->firstOrFail();
    $farFromBazaar = economySurvivorAt('Kyiv', ['scrip' => 100]);
    GearCondition::query()->create(['user_id' => $farFromBazaar->id, 'item_id' => $boots->id, 'durability' => 10]);

    $this->actingAs($farFromBazaar)->post(route('gear.repair'), ['item_id' => $boots->id])->assertSessionHas('toast');
    expect($farFromBazaar->fresh()->durabilityOf($boots))->toBe(10);

    $broke = economySurvivorAt('Warsaw', ['scrip' => 0]);
    GearCondition::query()->create(['user_id' => $broke->id, 'item_id' => $boots->id, 'durability' => 10]);
    $this->actingAs($broke)->post(route('gear.repair'), ['item_id' => $boots->id])->assertSessionHas('toast');
    expect($broke->fresh()->durabilityOf($boots))->toBe(10);

    $asNew = economySurvivorAt('Warsaw', ['scrip' => 100]);
    $this->actingAs($asNew)->post(route('gear.repair'), ['item_id' => $boots->id])->assertSessionHas('toast');
    expect($asNew->fresh()->scrip)->toBe(100);
});

test('a paid work cycle records its xp, value and length for the dashboard, and wears gear', function () {
    $user = economySurvivorAt('Kyiv');
    $boots = Item::query()->where('key', 'wellington_boots')->firstOrFail();
    $user->equipment()->create(['item_id' => $boots->id, 'slot' => EquipSlot::Feet]);
    $patrols = CityAction::query()->where('action_key', 'district_patrols')->firstOrFail();

    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $patrols->id]);
    Carbon::setTestNow(now()->addSeconds($user->fresh('activeWork')->activeWork->duration_seconds + 1));
    $this->get(route('dashboard'));
    Carbon::setTestNow();

    $cycle = ActivityEvent::query()->where('type', ActivityType::CyclePaid)->firstOrFail();
    expect($cycle->xp)->toBeGreaterThan(0)
        ->and($cycle->duration_seconds)->toBeGreaterThan(0)
        ->and($cycle->scrip_value)->not->toBeNull()
        ->and($user->fresh()->durabilityOf($boots))->toBe(100 - (int) config('shop.gear_wear_per_cycle'));
});

test('only admins can open the balance dashboard, which shows the economy', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.balance'))->assertForbidden();

    $earner = economySurvivorAt('Warsaw', ['name' => 'Kestrel Earner', 'scrip' => 0]);
    app(RecordScripChange::class)($earner, 300, ScripSource::BazaarSale);
    app(RecordScripChange::class)($earner, -40, ScripSource::GearRepair);
    $patrols = CityAction::query()->where('action_key', 'district_patrols')->firstOrFail();
    ActivityEvent::record($earner, ActivityType::CyclePaid, $patrols->id, details: ['xp' => 20, 'scrip_value' => 10, 'duration_seconds' => 1800]);
    ActivityEvent::record($earner, ActivityType::CyclePaid, $patrols->id, details: ['xp' => 20, 'scrip_value' => 10, 'duration_seconds' => 1800]);
    ActivityEvent::record($earner, ActivityType::Death, details: ['detail' => 'radiation']);
    $kyiv = City::query()->where('city', 'Kyiv')->value('id');
    $warsaw = City::query()->where('city', 'Warsaw')->value('id');
    ActivityEvent::record($earner, ActivityType::TravelLeg, details: ['origin_city_id' => $kyiv, 'destination_city_id' => $warsaw]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.balance'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="balance-created"', '300'], false)
        ->assertSeeInOrder(['data-test="balance-destroyed"', '40'], false)
        ->assertSeeInOrder(['data-test="balance-actions"', 'District patrols', '2', '40', '20'], false)
        ->assertSeeInOrder(['data-test="balance-deaths"', 'Radiation', '1'], false)
        ->assertSeeInOrder(['data-test="balance-routes"', 'Kyiv → Warsaw'], false)
        ->assertSee('Kestrel Earner');
});
