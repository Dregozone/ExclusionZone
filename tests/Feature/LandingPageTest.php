<?php

use App\Models\City;
use App\Models\CityAction;
use App\Models\Country;
use App\Models\User;
use App\Models\UserWork;

test('the landing page shows the seeded world counts instead of hard-coded ones', function () {
    $cityCount = City::query()->count();
    $countryCount = Country::query()->count();

    expect($cityCount)->toBeGreaterThan(12);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee("{$cityCount} places left standing")
        ->assertSee("{$countryCount}")
        ->assertDontSee('Twelve places left standing')
        ->assertSee(City::query()->orderByDesc('id')->value('city'));
});

test('the landing page live strip counts active survivors and running work loops', function () {
    $action = CityAction::query()->firstOrFail();

    User::factory()->count(2)->create(['last_active_at' => now()->subHours(3)]);
    User::factory()->create(['last_active_at' => now()->subDays(2)]);

    UserWork::query()->create([
        'user_id' => User::factory()->create()->id,
        'work_type' => 'city_action',
        'city_action_id' => $action->id,
        'skill_key' => $action->skill_key,
        'duration_seconds' => 60,
        'available_at' => now()->addMinute(),
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="live-active-survivors"', 'survivors active in the last 24 hours', '>2</dd>'], false)
        ->assertSeeInOrder(['data-test="live-cities"', 'cities to work in', '>'.City::query()->count().'</dd>'], false)
        ->assertSeeInOrder(['data-test="live-loops-running"', 'work loop running right now', '>1</dd>'], false)
        ->assertSee("Read the Survivor's Manual", false)
        ->assertSee(route('manual.guide', 'getting-started'));
});
