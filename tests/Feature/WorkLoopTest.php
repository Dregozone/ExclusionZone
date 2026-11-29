<?php

use App\Actions\Game\TrackSurvivalNeeds;
use App\HarmCause;
use App\Models\CityAction;
use App\Models\Item;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * @return array{0: User, 1: CityAction, 2: int}
 */
function startWorkLoop(): array
{
    $user = User::factory()->create();
    $action = CityAction::query()->where('action_key', 'district_patrols')->firstOrFail();
    $action->update(['base_duration_seconds' => 100, 'hunger_cost' => 0, 'fatigue_cost' => 0, 'reward_profile' => ['xp' => 1, 'item_key' => null]]);

    test()->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);

    return [$user, $action, $user->fresh('activeWork')->activeWork->duration_seconds];
}

test('a city action pays out and restarts its timer without the player acting', function () {
    [$user, $action, $duration] = startWorkLoop();
    $firstDeadline = $user->fresh('activeWork')->activeWork->available_at;

    $this->travel($duration + 1)->seconds();
    $this->artisan('work:advance-loops')->assertSuccessful();

    $work = $user->fresh('activeWork')->activeWork;

    expect($work->cycles_completed)->toBe(1)
        ->and($work->xp_earned)->toBe(1)
        ->and($work->available_at->equalTo($firstDeadline->addSeconds($work->duration_seconds)))->toBeTrue()
        ->and($user->fresh()->skillFor($action->skill_key)->xp)->toBe(1);
});

test('returning to the dashboard settles every cycle that finished while away', function () {
    [$user, $action, $duration] = startWorkLoop();

    $this->travel($duration * 3 + 1)->seconds();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('3 cycles completed');

    expect($user->fresh()->skillFor($action->skill_key)->xp)->toBe(3);
});

test('a settled cycle is not paid twice', function () {
    [$user, $action, $duration] = startWorkLoop();

    $this->travel($duration + 1)->seconds();
    $this->artisan('work:advance-loops');
    $this->artisan('work:advance-loops');

    expect($user->fresh()->skillFor($action->skill_key)->xp)->toBe(1);
});

test('stopping pays out finished cycles and forfeits the unfinished one', function () {
    [$user, $action, $duration] = startWorkLoop();

    $this->travel($duration + 1)->seconds();

    $this->actingAs($user)->post(route('work.cancel'))
        ->assertSessionHas('status', 'Work stopped after 1 cycle (+1 XP). The unfinished cycle earned nothing.');

    expect($user->fresh()->skillFor($action->skill_key)->xp)->toBe(1);
    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);
});

test('the loop ends with a report when the required items run out', function () {
    [$user, $action, $duration] = startWorkLoop();
    $item = Item::query()->firstOrFail();
    $action->update(['required_items' => [['item_key' => $item->key, 'quantity' => 1]]]);
    $user->inventoryItems()->create(['item_id' => $item->id, 'quantity' => 2]);

    $this->travel($duration * 5)->seconds();
    $this->artisan('work:advance-loops');

    expect($user->inventoryItems()->where('item_id', $item->id)->exists())->toBeFalse();
    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);

    $this->actingAs($user->fresh())->get(route('dashboard'))
        ->assertSee("{$action->label} stopped after 2 cycles (+2 XP). You need 1x {$item->name} to do that.");
});

test('the loop ends at the time limit and starting new work clears the report', function () {
    [$user, $action, $duration] = startWorkLoop();
    $action->update(['reward_profile' => ['xp' => 0, 'item_key' => null]]);

    $this->travel(30)->days();
    $this->artisan('work:advance-loops');

    $cyclesInLimit = (int) floor(8 * 3600 / $duration);

    expect($user->fresh()->last_work_report)->toContain("after {$cyclesInLimit} cycles")
        ->toContain('8 hour limit');
    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);

    $this->actingAs($user->fresh())->post(route('city-action.store'), ['city_action_id' => $action->id]);

    expect($user->fresh()->last_work_report)->toBeNull();
});

test('the loop ends when the player loses access to city actions', function () {
    [$user, , $duration] = startWorkLoop();
    $user->role->tasks()->detach();

    $this->travel($duration + 1)->seconds();
    $this->artisan('work:advance-loops');

    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);
    expect($user->fresh()->last_work_report)->toContain('stopped after 1 cycle');
});

test('work loops are settled every minute by the scheduler', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains($event->command, 'work:advance-loops'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');
});

test('travel is not repeated by the loop', function () {
    $user = User::factory()->create();
    $destination = $user->location->city->neighbors()->firstOrFail();

    $this->actingAs($user)->post(route('travel.store'), ['city_id' => $destination->id]);

    $this->travel(1)->days();
    $this->artisan('work:advance-loops');

    $this->assertDatabaseHas('user_works', ['user_id' => $user->id, 'work_type' => 'travel']);
    expect($user->fresh('location')->location->city_id)->not->toBe($destination->id);
});

/**
 * A second, quick Kyiv action to queue after the loop from startWorkLoop().
 */
function queueableKyivAction(): CityAction
{
    $action = CityAction::query()->where('action_key', 'black_market_barter')->firstOrFail();
    $action->update(['base_duration_seconds' => 100, 'hunger_cost' => 0, 'fatigue_cost' => 0, 'required_items' => null, 'reward_profile' => ['xp' => 1, 'item_key' => null]]);

    return $action;
}

test('the queued action starts with a fresh limit when the loop reaches the time limit', function () {
    [$user, $action] = startWorkLoop();
    $next = queueableKyivAction();

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id])
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, "{$next->label} is queued"));

    $this->travel(9)->hours();
    $this->artisan('work:advance-loops');

    $work = $user->fresh('activeWork')->activeWork;

    expect($work)->not->toBeNull()
        ->and($work->city_action_id)->toBe($next->id)
        ->and($work->next_city_action_id)->toBeNull()
        ->and($work->created_at->diffInMinutes(now()))->toBeLessThan(1)
        ->and($user->fresh()->last_work_report)->toContain('8 hour limit')->toContain("Your queued {$next->label} has started.");
});

test('the queued action starts when the first loop runs out of items', function () {
    [$user, $action, $duration] = startWorkLoop();
    $next = queueableKyivAction();
    $item = Item::query()->firstOrFail();
    $action->update(['required_items' => [['item_key' => $item->key, 'quantity' => 1]]]);
    $user->inventoryItems()->create(['item_id' => $item->id, 'quantity' => 1]);

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);

    $this->travel($duration * 3)->seconds();
    $this->artisan('work:advance-loops');

    expect($user->fresh('activeWork')->activeWork?->city_action_id)->toBe($next->id);
});

test('the queued action does not start after the survivor dies', function () {
    [$user, , $duration] = startWorkLoop();
    $next = queueableKyivAction();

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);

    app(TrackSurvivalNeeds::class)->harm($user->fresh(), 1000, HarmCause::Exhaustion);

    $this->travel($duration + 1)->seconds();
    $this->artisan('work:advance-loops');

    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);
});

test('a queued action whose requirements are not met is cleared with the reason', function () {
    [$user] = startWorkLoop();
    $next = queueableKyivAction();
    $next->update(['min_level' => 90]);

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);

    $this->travel(9)->hours();
    $this->artisan('work:advance-loops');

    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);
    expect($user->fresh()->last_work_report)->toContain("Your queued {$next->label} couldn't start, so the queue was cleared");
});

test('cancelling work clears the queue, and the queue can be cleared on its own', function () {
    [$user] = startWorkLoop();
    $next = queueableKyivAction();

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);
    $this->actingAs($user)->post(route('work.queue.clear'))->assertSessionHas('status');

    expect($user->fresh('activeWork')->activeWork->next_city_action_id)->toBeNull();

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);
    $this->actingAs($user)->post(route('work.cancel'));

    $this->travel(9)->hours();
    $this->artisan('work:advance-loops');

    $this->assertDatabaseMissing('user_works', ['user_id' => $user->id]);
});

test('only one action can be queued, and only in the city of the loop', function () {
    [$user] = startWorkLoop();
    $next = queueableKyivAction();
    $elsewhere = CityAction::query()->where('city_id', '!=', $next->city_id)->firstOrFail();
    $other = CityAction::query()->where('city_id', $next->city_id)->whereKeyNot([$next->id])->where('action_key', '!=', 'district_patrols')->firstOrFail();

    $this->actingAs($user)->from(route('dashboard'))->post(route('work.queue'), ['city_action_id' => $elsewhere->id])
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['text'] === 'You can only queue an action in the city you are working in.');

    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $next->id]);
    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $other->id]);

    expect($user->fresh('activeWork')->activeWork->next_city_action_id)->toBe($other->id);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('data-test="queued-action"', false)
        ->assertSee($other->label);
});

test('an action queued during travel starts on arrival at the last stop', function () {
    $user = User::factory()->create();
    $destination = $user->location->city->neighbors()->firstOrFail();
    $destination->update(['trouble_chance_pct' => 0]);
    $atDestination = CityAction::query()->where('city_id', $destination->id)->firstOrFail();
    $atDestination->update(['min_level' => 1, 'required_items' => null, 'required_gear' => null]);

    $this->actingAs($user)->post(route('travel.store'), ['city_id' => $destination->id]);
    $this->actingAs($user)->post(route('work.queue'), ['city_action_id' => $atDestination->id])->assertSessionHas('status');

    $this->travel(1)->days();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    expect($user->fresh('activeWork')->activeWork?->city_action_id)->toBe($atDestination->id);
});
