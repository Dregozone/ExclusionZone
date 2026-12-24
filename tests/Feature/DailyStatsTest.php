<?php

use App\ActivityType;
use App\Console\Commands\AdvanceWorkLoops;
use App\Console\Commands\RollWeather;
use App\Models\ActivityEvent;
use App\Models\CityAction;
use App\Models\Login;
use App\Models\User;
use App\Models\UserActiveDay;
use App\Models\UserWork;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config(['services.stats.token' => 'secret-token']);
});

function statsRequest(string $query = '', string $token = 'secret-token')
{
    return test()->withToken($token)->getJson('/api/stats/daily'.$query);
}

test('stats endpoint is off when no token is configured', function () {
    config(['services.stats.token' => null]);

    statsRequest()->assertNotFound();
});

test('stats endpoint rejects a wrong or missing token', function () {
    statsRequest('', 'wrong')->assertUnauthorized();
    $this->getJson('/api/stats/daily')->assertUnauthorized();
});

test('stats endpoint returns counts for the requested day', function () {
    $inside = User::factory()->create(['created_at' => '2026-10-12 10:00:00']);
    User::factory()->create(['created_at' => '2026-10-12 11:00:00']);
    User::factory()->create(['created_at' => '2026-10-10 11:00:00']);
    User::factory()->create(['created_at' => '2026-10-13 11:00:00']);

    Login::create(['user_id' => $inside->id, 'created_at' => '2026-10-12 09:00:00']);
    Login::create(['user_id' => $inside->id, 'created_at' => '2026-10-12 12:00:00']);
    Login::create(['user_id' => User::query()->latest('id')->value('id'), 'created_at' => '2026-10-13 12:00:00']);

    statsRequest('?date=2026-10-12')
        ->assertOk()
        ->assertJsonPath('app', 'Exclusion Zone')
        ->assertJsonPath('date', '2026-10-12')
        ->assertJsonPath('signups', 2)
        ->assertJsonPath('logins.total', 2)
        ->assertJsonPath('logins.unique', 1)
        ->assertJsonPath('users.total', 3);
});

test('stats endpoint counts active users in 7 and 30 day windows', function () {
    User::factory()->create(['last_active_at' => '2026-10-12 08:00:00']);
    User::factory()->create(['last_active_at' => '2026-10-02 08:00:00']);
    User::factory()->create(['last_active_at' => '2026-08-01 08:00:00']);

    statsRequest('?date=2026-10-12')
        ->assertJsonPath('users.active_7d', 1)
        ->assertJsonPath('users.active_30d', 2);
});

test('stats endpoint defaults to yesterday', function () {
    Carbon::setTestNow('2026-10-15 12:00:00');

    statsRequest()->assertOk()->assertJsonPath('date', '2026-10-14');

    Carbon::setTestNow();
});

test('stats endpoint rejects an invalid date', function () {
    statsRequest('?date=nope')->assertUnprocessable();
});

test('logging in records a login without extra data', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(Login::query()->where('user_id', $user->id)->count())->toBe(1);
    expect(Login::query()->first()->getAttributes())->toHaveKeys(['id', 'user_id', 'created_at'])
        ->and(count(Login::query()->first()->getAttributes()))->toBe(3);
});

test('authenticated requests update last active at at most every five minutes', function () {
    $user = User::factory()->create();

    Carbon::setTestNow('2026-10-15 12:00:00');
    $this->actingAs($user)->get(route('dashboard'));
    expect($user->fresh()->last_active_at->toDateTimeString())->toBe('2026-10-15 12:00:00');

    Carbon::setTestNow('2026-10-15 12:03:00');
    $this->actingAs($user)->get(route('dashboard'));
    expect($user->fresh()->last_active_at->toDateTimeString())->toBe('2026-10-15 12:00:00');

    Carbon::setTestNow('2026-10-15 12:05:00');
    $this->actingAs($user)->get(route('dashboard'));
    expect($user->fresh()->last_active_at->toDateTimeString())->toBe('2026-10-15 12:05:00');

    Carbon::setTestNow();
});

function logActivity(User $user, ActivityType $type, string $at, ?int $cityActionId = null, int $quantity = 1): void
{
    ActivityEvent::query()->create([
        'user_id' => $user->id,
        'type' => $type,
        'city_action_id' => $cityActionId,
        'quantity' => $quantity,
    ])->forceFill(['created_at' => $at])->save();
}

test('stats endpoint reports D1, D7 and D30 retention from active days and logins', function () {
    $dayOneStays = User::factory()->create(['created_at' => '2026-10-11 10:00:00']);
    User::factory()->create(['created_at' => '2026-10-11 11:00:00']);
    $daySevenLogsIn = User::factory()->create(['created_at' => '2026-10-05 10:00:00']);
    $daySevenWrongDay = User::factory()->create(['created_at' => '2026-10-05 12:00:00']);

    UserActiveDay::query()->create(['user_id' => $dayOneStays->id, 'active_on' => '2026-10-12']);
    Login::create(['user_id' => $daySevenLogsIn->id, 'created_at' => '2026-10-12 08:00:00']);
    UserActiveDay::query()->create(['user_id' => $daySevenWrongDay->id, 'active_on' => '2026-10-11']);

    statsRequest('?date=2026-10-12')
        ->assertOk()
        ->assertJsonPath('retention.d1', ['signups' => 2, 'active' => 1, 'percent' => 50])
        ->assertJsonPath('retention.d7', ['signups' => 2, 'active' => 1, 'percent' => 50])
        ->assertJsonPath('retention.d30', ['signups' => 0, 'active' => 0, 'percent' => null]);
});

test('stats endpoint reports the day\'s activity and top actions by cycles', function () {
    $user = User::factory()->create(['created_at' => '2026-10-01 10:00:00']);
    [$first, $second] = CityAction::query()->orderBy('id')->take(2)->get()->all();

    logActivity($user, ActivityType::LoopStarted, '2026-10-12 09:00:00', $first->id);
    logActivity($user, ActivityType::CyclePaid, '2026-10-12 09:05:00', $first->id);
    logActivity($user, ActivityType::CyclePaid, '2026-10-12 09:10:00', $second->id);
    logActivity($user, ActivityType::CyclePaid, '2026-10-12 09:15:00', $second->id);
    logActivity($user, ActivityType::CyclePaid, '2026-10-13 09:15:00', $first->id);
    logActivity($user, ActivityType::TravelLeg, '2026-10-12 10:00:00');
    logActivity($user, ActivityType::Death, '2026-10-12 11:00:00');

    statsRequest('?date=2026-10-12')
        ->assertOk()
        ->assertJsonPath('activity.loops_started', 1)
        ->assertJsonPath('activity.cycles_paid', 3)
        ->assertJsonPath('activity.travel_legs', 1)
        ->assertJsonPath('activity.deaths', 1)
        ->assertJsonPath('activity.radio_messages', 0)
        ->assertJsonPath('activity.trades_completed', 0)
        ->assertJsonPath('activity.top_actions.0', ['action' => $second->label, 'city' => $second->city->city, 'cycles' => 2])
        ->assertJsonPath('activity.top_actions.1.cycles', 1)
        ->assertJsonCount(2, 'activity.top_actions');
});

test('stats endpoint reports how far the day\'s sign-ups got', function () {
    $keen = User::factory()->create(['created_at' => '2026-10-12 10:00:00']);
    $starter = User::factory()->create(['created_at' => '2026-10-12 11:00:00']);
    User::factory()->create(['created_at' => '2026-10-12 12:00:00']);
    $veteran = User::factory()->create(['created_at' => '2026-09-01 12:00:00']);

    foreach ([ActivityType::LoopStarted, ActivityType::CyclePaid, ActivityType::TravelLeg, ActivityType::BazaarSale] as $type) {
        logActivity($keen, $type, '2026-10-13 10:00:00');
        logActivity($veteran, $type, '2026-10-12 10:00:00');
    }

    logActivity($starter, ActivityType::LoopStarted, '2026-10-12 11:30:00');

    statsRequest('?date=2026-10-12')
        ->assertOk()
        ->assertJsonPath('funnel', [
            'signups' => 3,
            'started_first_loop' => 2,
            'finished_first_cycle' => 1,
            'travelled' => 1,
            'sold_at_bazaar' => 1,
        ]);
});

test('stats endpoint health flags the scheduler as stopped when the last run is stale or missing', function () {
    Carbon::setTestNow('2026-10-15 12:00:00');

    statsRequest()->assertJsonPath('health.scheduler_ok', false)
        ->assertJsonPath('health.work_loops_last_finished_at', null);

    $this->artisan('work:advance-loops')->assertSuccessful();
    $this->artisan('weather:roll')->assertSuccessful();

    statsRequest()
        ->assertJsonPath('health.scheduler_ok', true)
        ->assertJsonPath('health.work_loops_ok', true)
        ->assertJsonPath('health.weather_ok', true);

    Carbon::setTestNow('2026-10-15 12:06:00');

    statsRequest()
        ->assertJsonPath('health.scheduler_ok', false)
        ->assertJsonPath('health.work_loops_ok', false)
        ->assertJsonPath('health.weather_ok', true);

    Cache::forever(AdvanceWorkLoops::LAST_FINISHED_CACHE_KEY, now()->toIso8601String());
    Cache::forever(RollWeather::LAST_FINISHED_CACHE_KEY, now()->subMinutes(71)->toIso8601String());

    statsRequest()
        ->assertJsonPath('health.work_loops_ok', true)
        ->assertJsonPath('health.weather_ok', false)
        ->assertJsonPath('health.scheduler_ok', false);

    Carbon::setTestNow();
});

test('playing the game logs the events the daily stats count', function () {
    $user = User::factory()->create();
    $action = CityAction::query()->where('action_key', 'black_market_barter')->first()
        ?? CityAction::query()->whereNull('required_items')->firstOrFail();
    $user->location()->update(['country_id' => $action->city->country_id, 'city_id' => $action->city_id]);

    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);

    expect(ActivityEvent::query()->where('type', ActivityType::LoopStarted)->where('user_id', $user->id)->count())->toBe(1);

    UserWork::query()->whereBelongsTo($user)->update(['available_at' => now()->subSecond()]);
    $this->artisan('work:advance-loops')->assertSuccessful();

    expect(ActivityEvent::query()->where('type', ActivityType::CyclePaid)->where('user_id', $user->id)->where('city_action_id', $action->id)->count())->toBe(1);
});

test('activity is recorded once per survivor per London day, even within the hour', function () {
    $user = User::factory()->create();

    // 23:30 and 00:10 in London (British Summer Time), 40 minutes apart.
    Carbon::setTestNow('2026-10-15 22:30:00');
    $this->actingAs($user)->get(route('dashboard'));

    Carbon::setTestNow('2026-10-15 23:10:00');
    $this->actingAs($user)->get(route('dashboard'));
    $this->actingAs($user)->get(route('dashboard'));

    expect(UserActiveDay::query()->where('user_id', $user->id)->pluck('active_on')->map->toDateString()->all())
        ->toBe(['2026-10-15', '2026-10-16']);

    Carbon::setTestNow();
});

test('stats endpoint throttles token guesses', function () {
    foreach (range(1, 30) as $attempt) {
        statsRequest('', "guess-{$attempt}")->assertUnauthorized();
    }

    statsRequest()->assertTooManyRequests();
});
