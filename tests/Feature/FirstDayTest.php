<?php

use App\Actions\Game\GuideFirstDay;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Item;
use App\Models\User;
use App\Models\UserQuest;
use App\Models\UserWork;

function registerSurvivor(): User
{
    test()->post(route('register.store'), [
        'name' => 'Nova Survivor',
        'email' => 'nova@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    return User::query()->where('email', 'nova@example.test')->sole();
}

function firstDayStep(User $user): ?string
{
    return app(GuideFirstDay::class)->currentStep($user->fresh())['label'] ?? null;
}

function patrolAction(): CityAction
{
    $action = CityAction::query()->where('action_key', 'district_patrols')->firstOrFail();
    $action->update(['base_duration_seconds' => 300, 'reward_profile' => ['xp' => 5, 'item_key' => null]]);

    return $action;
}

test('a newly registered survivor starts the first day chain with a fast first win lined up', function () {
    $user = registerSurvivor();

    expect(firstDayStep($user))->toBe('Start a work loop')
        ->and($user->first_cycle_boost_pending)->toBeTrue()
        ->and($user->first_win_pending)->toBeTrue();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="first-day"', false)
        ->assertSee('First day · step 1 of 6');
});

test('existing and factory-made survivors are not enrolled', function () {
    $user = User::factory()->create();

    expect(firstDayStep($user))->toBeNull()
        ->and($user->fresh()->first_cycle_boost_pending)->toBeFalse();

    $this->actingAs($user)->get(route('dashboard'))->assertDontSee('data-test="first-day"', false);
});

test('the first cycle is short only once, always drops the starter item and levels the skill up', function () {
    $user = registerSurvivor();
    $action = patrolAction();

    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);
    $firstWork = UserWork::query()->whereBelongsTo($user)->sole();

    expect($firstWork->duration_seconds)->toBe(30)
        ->and(firstDayStep($user))->toBe('Collect a finished cycle');

    $this->travel(31)->seconds();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('First haul!');

    $user->refresh();
    $borscht = Item::query()->where('key', 'borscht')->firstOrFail();

    expect($user->inventoryItems()->where('item_id', $borscht->id)->value('quantity'))->toBe(2)
        ->and($user->skillFor('scavenging')->level)->toBe(2)
        ->and($user->first_win_pending)->toBeFalse()
        ->and($user->first_win_report)->toBeNull()
        ->and(firstDayStep($user))->toBe('Eat something')
        ->and(UserWork::query()->whereBelongsTo($user)->value('duration_seconds'))->toBeGreaterThan(30);

    $this->actingAs($user)->post(route('work.cancel'));
    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);

    expect(UserWork::query()->whereBelongsTo($user)->value('duration_seconds'))->toBeGreaterThan(30);
});

test('each step completes from the real action, pays its reward, and the chain finishes', function () {
    $user = registerSurvivor();
    $action = patrolAction();

    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);
    $this->travel(31)->seconds();
    $this->artisan('work:advance-loops');
    $this->actingAs($user)->post(route('work.cancel'));

    expect(firstDayStep($user))->toBe('Eat something');

    $borscht = Item::query()->where('key', 'borscht')->firstOrFail();
    $this->actingAs($user)->post(route('food.eat'), ['item_id' => $borscht->id])->assertSessionHas('status');

    $hardHat = Item::query()->where('key', 'hard_hat')->firstOrFail();
    expect(firstDayStep($user))->toBe('Equip an item')
        ->and($user->inventoryItems()->where('item_id', $hardHat->id)->exists())->toBeTrue();

    $this->actingAs($user)->get(route('dashboard'))->assertSee('data-test="pda-tab-highlight-gear"', false);

    $this->actingAs($user)->postJson(route('gear.equip'), ['item_id' => $hardHat->id])->assertOk();
    expect(firstDayStep($user))->toBe('Travel to a neighbouring city');

    $warsaw = City::query()->where('city', 'Warsaw')->firstOrFail();
    $warsaw->update(['trouble_chance_pct' => 0]);
    $this->actingAs($user)->post(route('travel.store'), ['city_id' => $warsaw->id]);
    $this->travel(1)->days();
    $this->actingAs($user)->get(route('dashboard'));

    expect(firstDayStep($user))->toBe('Sell something at a bazaar');

    $scripBefore = $user->fresh()->scrip;
    $this->actingAs($user)->postJson(route('bazaar.sell'), ['item_id' => $borscht->id, 'quantity' => 1])->assertOk();

    $chain = UserQuest::query()->whereBelongsTo($user)->whereHas('quest', fn ($query) => $query->where('quest_type', 'tutorial'))->sole();

    expect($chain->status)->toBe('completed')
        ->and(firstDayStep($user))->toBeNull()
        ->and($user->fresh()->scrip)->toBeGreaterThan($scripBefore + 50);
});

test('only the current step counts', function () {
    $user = registerSurvivor();

    expect(app(GuideFirstDay::class)->record($user, 'eat'))->toBeNull()
        ->and(firstDayStep($user))->toBe('Start a work loop');
});

test('a survivor can skip the guide, and nothing is locked while it runs', function () {
    $user = registerSurvivor();

    $this->actingAs($user)->post(route('first-day.skip'))->assertRedirect(route('dashboard'));

    expect(firstDayStep($user))->toBeNull();
    $this->actingAs($user)->get(route('dashboard'))->assertDontSee('data-test="first-day"', false);
});
