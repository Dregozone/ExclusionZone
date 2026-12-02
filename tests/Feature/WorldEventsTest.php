<?php

use App\Actions\Game\CalculateWorkDuration;
use App\Actions\Game\ExposeToHazards;
use App\Actions\Game\MeetTroubleOnArrival;
use App\Actions\Game\PerformCityAction;
use App\Livewire\Admin\ManageWorldEvents;
use App\Models\City;
use App\Models\CityAction;
use App\Models\RadioMessage;
use App\Models\TroubleEncounter;
use App\Models\TroubleType;
use App\Models\User;
use App\Models\WorldEvent;
use App\Weather;
use App\WorldEventType;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Lottery;
use Livewire\Livewire;

function worldEventCity(string $name): City
{
    return City::query()->where('city', $name)->firstOrFail();
}

function worldEventSurvivorIn(string $cityName, array $attributes = []): User
{
    $city = worldEventCity($cityName);
    $city->update(['weather' => Weather::Clear]);
    $user = User::factory()->create($attributes);
    $user->location()->update(['city_id' => $city->id, 'country_id' => $city->country_id]);

    return $user->fresh();
}

function fishingActionIn(string $cityName): CityAction
{
    return CityAction::query()->whereBelongsTo(worldEventCity($cityName))->where('skill_key', 'fishing')->whereNull('required_items')->orderBy('min_level')->firstOrFail();
}

test('a fish run boosts fishing experience and catch only in its cities and only while it runs', function () {
    $performCityAction = app(PerformCityAction::class);
    $gdanskFishing = fishingActionIn('Gdansk');
    $seattleFishing = fishingActionIn('Seattle');
    $baseXp = (int) data_get($gdanskFishing->reward_profile, 'xp');
    $baseQuantity = (int) data_get($gdanskFishing->reward_profile, 'quantity', 1);

    WorldEvent::factory()->ofType(WorldEventType::FishRun, [worldEventCity('Gdansk')->id])->create([
        'starts_at' => now()->subMinutes(30),
        'ends_at' => now()->addMinutes(30),
    ]);

    $gdanskAngler = worldEventSurvivorIn('Gdansk');
    $gdanskAngler->skills()->whereRelation('skill', 'key', 'fishing')->update(['level' => 60]);
    $gdanskAngler = $gdanskAngler->fresh();
    $during = $performCityAction($gdanskAngler, $gdanskFishing, Weather::Clear, now());

    expect($during['xp'])->toBe((int) ceil($baseXp * 1.5))
        ->and($during['quantity'])->toBe($baseQuantity * 2)
        ->and($during['event_bonuses'])->toContain('fish run bonus');

    $after = $performCityAction($gdanskAngler, $gdanskFishing, Weather::Clear, now()->addHour());
    expect($after['xp'])->toBe($baseXp)->and($after['quantity'])->toBe($baseQuantity);

    $seattleAngler = worldEventSurvivorIn('Seattle');
    $seattleAngler->skills()->whereRelation('skill', 'key', 'fishing')->update(['level' => 60]);
    $elsewhere = $performCityAction($seattleAngler->fresh(), $seattleFishing, Weather::Clear, now());
    expect($elsewhere['xp'])->toBe((int) data_get($seattleFishing->reward_profile, 'xp'));
});

test('a radiation storm adds radiation harm and slows work only in its cities', function () {
    $kyiv = worldEventCity('Kyiv');
    $warsaw = worldEventCity('Warsaw');
    $kyiv->update(['radiation_damage' => 0]);
    $warsaw->update(['radiation_damage' => 0]);
    WorldEvent::factory()->ofType(WorldEventType::RadiationStorm, [$kyiv->id])->create();

    $exposed = worldEventSurvivorIn('Kyiv');
    app(ExposeToHazards::class)->afterTravelLeg($exposed, $kyiv->fresh(), Weather::Clear);
    expect($exposed->fresh()->health)->toBe(100 - (int) config('world_events.types.radiation_storm.modifiers.radiation_damage_bonus'));

    $safe = worldEventSurvivorIn('Warsaw');
    app(ExposeToHazards::class)->afterTravelLeg($safe, $warsaw->fresh(), Weather::Clear);
    expect($safe->fresh()->health)->toBe(100);

    $kyivAction = CityAction::query()->whereBelongsTo($kyiv)->firstOrFail();
    $warsawAction = CityAction::query()->whereBelongsTo($warsaw)->firstOrFail();
    $calculator = app(CalculateWorkDuration::class);
    $stormDuration = $calculator->forCityAction($exposed->fresh('location.city', 'skills'), $kyivAction);
    $warsawDuringStorm = $calculator->forCityAction($safe->fresh('location.city', 'skills'), $warsawAction);

    WorldEvent::query()->update(['ends_at' => now()->subMinute()]);

    expect($stormDuration)->toBe((int) ceil($calculator->forCityAction($exposed->fresh('location.city', 'skills'), $kyivAction) * 1.15))
        ->and($warsawDuringStorm)->toBe($calculator->forCityAction($safe->fresh('location.city', 'skills'), $warsawAction));
});

test('scavenging in a radiation storm can turn up a rare find', function () {
    Lottery::alwaysWin();
    $kyiv = worldEventCity('Kyiv');
    $scavenging = CityAction::query()->whereBelongsTo($kyiv)->where('skill_key', 'scavenging')->where('min_level', '<=', 1)->whereNull('required_items')->firstOrFail();
    WorldEvent::factory()->ofType(WorldEventType::RadiationStorm, [$kyiv->id])->create();
    $user = worldEventSurvivorIn('Kyiv');

    $reward = app(PerformCityAction::class)($user, $scavenging, Weather::Clear, now());

    expect($reward['event_bonuses'][0] ?? '')->toStartWith('radiation storm find: +1 ')
        ->and($user->inventoryItems()->whereHas('item', fn ($query) => $query->whereIn('key', config('world_events.types.radiation_storm.modifiers.rare_find_item_keys')))->exists())->toBeTrue();
});

test('a raider surge raises trouble on arrival and doubles trouble loot in its cities', function () {
    useLinearXpCurve();
    $kyiv = worldEventCity('Kyiv');
    $warsaw = worldEventCity('Warsaw');
    $kyiv->update(['trouble_chance_pct' => 40]);
    $warsaw->update(['trouble_chance_pct' => 40]);
    WorldEvent::factory()->ofType(WorldEventType::RaiderSurge, [$kyiv->id])->create();

    $meetTrouble = app(MeetTroubleOnArrival::class);
    expect($meetTrouble->chancePercent($kyiv->fresh(), true))->toBe(65)
        ->and($meetTrouble->chancePercent($warsaw->fresh(), true))->toBe(40);

    Lottery::alwaysWin();
    $looters = TroubleType::query()->where('key', 'barricade_looters')->firstOrFail();
    $user = worldEventSurvivorIn('Kyiv');
    TroubleEncounter::query()->create(['user_id' => $user->id, 'city_id' => $kyiv->id, 'trouble_type_id' => $looters->id, 'origin_city_id' => $warsaw->id]);

    $this->actingAs($user)->post(route('trouble.attack'))->assertRedirect(route('dashboard'));

    expect($user->inventoryItems()->where('item_id', $looters->loot_item_id)->value('quantity'))->toBe($looters->loot_quantity * 2);
});

test('survivors in a supply drop city can search it once while it lasts', function () {
    $kyiv = worldEventCity('Kyiv');
    $drop = WorldEvent::factory()->ofType(WorldEventType::SupplyDrop, [$kyiv->id])->create();
    $user = worldEventSurvivorIn('Kyiv', ['scrip' => 0]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('data-test="world-event-supply_drop"', false)
        ->assertSee('data-test="search-supply-drop"', false);

    $this->post(route('world-events.search-supply-drop', $drop))->assertSessionHas('status');

    expect($user->fresh()->scrip)->toBe((int) config('world_events.types.supply_drop.modifiers.scrip'))
        ->and($user->inventoryItems()->whereRelation('item', 'key', 'sealed_rations')->value('quantity'))->toBe(3);

    $this->post(route('world-events.search-supply-drop', $drop))->assertSessionHas('toast');
    expect($user->fresh()->scrip)->toBe((int) config('world_events.types.supply_drop.modifiers.scrip'));
    $this->get(route('dashboard'))->assertDontSee('data-test="search-supply-drop"', false);

    $outsider = worldEventSurvivorIn('Warsaw', ['scrip' => 0]);
    $this->actingAs($outsider)->post(route('world-events.search-supply-drop', $drop))->assertSessionHas('toast');
    expect($outsider->fresh()->scrip)->toBe(0);

    $drop->update(['ends_at' => now()->subMinute()]);
    $late = worldEventSurvivorIn('Kyiv', ['scrip' => 0]);
    $this->actingAs($late)->post(route('world-events.search-supply-drop', $drop))->assertSessionHas('toast');
    expect($late->fresh()->scrip)->toBe(0);
});

test('the scheduler starts a random event every few hours and announces it on channel 7', function () {
    $scheduled = collect(app(Schedule::class)->events())
        ->first(fn (ScheduledEvent $event): bool => str_contains($event->command, 'world-events:start'));

    expect($scheduled)->not->toBeNull()
        ->and($scheduled->expression)->toBe('7 */'.config('world_events.interval_hours').' * * *');

    $this->artisan('world-events:start')->assertSuccessful();

    $event = WorldEvent::query()->sole();
    expect($event->isActive())->toBeTrue()
        ->and($event->city_ids)->not->toBeEmpty();

    $bulletin = RadioMessage::query()->sole();
    expect($bulletin->user_id)->toBeNull()
        ->and($bulletin->is_announcement)->toBeTrue()
        ->and($bulletin->body)->toContain($event->type->label());
});

test('the scheduler holds off while enough events are running or when switched off', function () {
    WorldEvent::factory()->count((int) config('world_events.max_active'))->create();

    $this->artisan('world-events:start')->assertSuccessful();
    expect(WorldEvent::query()->count())->toBe((int) config('world_events.max_active'));

    WorldEvent::query()->delete();
    config(['world_events.enabled' => false]);
    $this->artisan('world-events:start')->assertSuccessful();
    expect(WorldEvent::query()->count())->toBe(0);
});

test('admins can start and stop events by hand', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(ManageWorldEvents::class)
        ->set('type', 'fish_run')
        ->set('area', 'Europe')
        ->set('durationMinutes', 45)
        ->call('start')
        ->assertHasNoErrors();

    $event = WorldEvent::query()->sole();
    expect($event->type)->toBe(WorldEventType::FishRun)
        ->and($event->started_by)->toBe($admin->id)
        ->and($event->ends_at->diffInMinutes($event->starts_at, true))->toEqual(45)
        ->and($event->city_ids)->toContain(worldEventCity('Gdansk')->id)
        ->and($event->city_ids)->not->toContain(worldEventCity('Kyiv')->id);

    Livewire::actingAs($admin)->test(ManageWorldEvents::class)->call('stop', $event->id);

    expect($event->fresh()->isActive())->toBeFalse()
        ->and(RadioMessage::query()->latest('id')->value('body'))->toContain('has passed');
});

test('only admins can open the world events screen', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.world-events'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.world-events'))->assertOk();
});

test('running events show as banners on the world map and only in affected cities on the city menu', function () {
    WorldEvent::factory()->ofType(WorldEventType::RaiderSurge, [worldEventCity('Kyiv')->id])->create(['area_label' => 'Europe']);

    $this->get(route('world-map'))->assertOk()->assertSee('data-test="world-event-raider_surge"', false)->assertSee('Raider surge');

    $this->actingAs(worldEventSurvivorIn('Kyiv'))->get(route('dashboard'))->assertSee('data-test="world-event-raider_surge"', false);
    $this->actingAs(worldEventSurvivorIn('Warsaw'))->get(route('dashboard'))->assertDontSee('data-test="world-event-raider_surge"', false);
});

test('an event still starts when the broadcast server is down', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 1,
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.useTLS' => false,
    ]);

    $this->artisan('world-events:start')->assertSuccessful();

    expect(WorldEvent::query()->count())->toBe(1)
        ->and(RadioMessage::query()->count())->toBe(1);
});
