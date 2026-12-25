<?php

use App\Actions\Game\TrackDailyContracts;
use App\Actions\Game\TrackPdaAlerts;
use App\Models\CityAction;
use App\Models\DailyContract;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Support\Carbon;

function contracts(): TrackDailyContracts
{
    return app(TrackDailyContracts::class);
}

/**
 * Do whatever each of today's contracts asks, and return the completion lines.
 *
 * @return list<string>
 */
function finishAllContracts(User $user): array
{
    $lines = [];

    foreach (contracts()->forToday($user) as $contract) {
        $done = match ($contract->kind) {
            DailyContract::KIND_CYCLES => fn (): array => contracts()->recordCycle($user, $contract->cityAction),
            DailyContract::KIND_BAZAAR_SCRIP => fn (): array => contracts()->recordBazaarSale($user, $contract->target),
            DailyContract::KIND_TRAVEL_LEGS => fn (): array => contracts()->recordTravelLeg($user),
        };

        foreach (range(1, $contract->kind === DailyContract::KIND_BAZAAR_SCRIP ? 1 : $contract->target) as $step) {
            $lines = [...$lines, ...$done()];
        }
    }

    return $lines;
}

test('a survivor gets three contracts a day, made once, from actions they can do where they stand', function () {
    $user = User::factory()->create();
    CityAction::query()->where('city_id', $user->location->city_id)->where('action_key', '!=', 'district_patrols')->update(['min_level' => 99]);

    $first = contracts()->forToday($user);
    $again = contracts()->forToday($user);

    expect($first->pluck('difficulty')->all())->toBe(['easy', 'medium', 'travel'])
        ->and($again->pluck('id')->all())->toBe($first->pluck('id')->all())
        ->and(DailyContract::query()->count())->toBe(3)
        ->and($first->first()->cityAction->action_key)->toBe('district_patrols');
});

test('an easy work contract is left out when nothing here can be done', function () {
    $user = User::factory()->create();
    CityAction::query()->where('city_id', $user->location->city_id)->update(['min_level' => 99]);

    expect(contracts()->forToday($user)->pluck('difficulty')->all())->toBe(['medium', 'travel']);
});

test('new contracts are drawn after midnight in London', function () {
    $user = User::factory()->create();

    Carbon::setTestNow('2026-11-30 23:30:00');
    contracts()->forToday($user);

    Carbon::setTestNow('2026-12-01 00:10:00');
    contracts()->forToday($user);

    expect(DailyContract::query()->count())->toBe(6);

    Carbon::setTestNow();
});

test('work cycles advance the matching contract and pay its reward once', function () {
    // Midday, so moving the clock on below can't cross midnight into the next day's contracts.
    $this->travelTo(now()->setTime(12, 0));

    $user = User::factory()->create(['scrip' => 0]);
    $action = CityAction::query()->where('action_key', 'district_patrols')->firstOrFail();
    $action->update(['base_duration_seconds' => 100, 'hunger_cost' => 0, 'fatigue_cost' => 0, 'reward_profile' => ['xp' => 0, 'item_key' => null]]);
    CityAction::query()->where('city_id', $action->city_id)->whereKeyNot($action->id)->update(['min_level' => 99]);
    config(['contracts.easy.cycles' => 2]);

    $contract = contracts()->forToday($user)->firstWhere('difficulty', 'easy');
    $xpBefore = $user->skillFor('scavenging')->xp;

    $this->actingAs($user)->post(route('city-action.store'), ['city_action_id' => $action->id]);
    $this->travel(UserWork::query()->whereBelongsTo($user)->value('duration_seconds') * 5)->seconds();
    $this->artisan('work:advance-loops');

    expect($contract->fresh()->progress)->toBe(2)
        ->and($contract->fresh()->completed_at)->not->toBeNull()
        ->and($user->fresh()->scrip)->toBe((int) config('contracts.easy.reward_scrip'))
        ->and($user->fresh()->skillFor('scavenging')->xp)->toBeGreaterThan($xpBefore);
});

test('bazaar sales and travel legs count towards their contracts', function () {
    $user = User::factory()->create();
    [, $medium, $travel] = contracts()->forToday($user)->all();

    contracts()->recordBazaarSale($user, 100);
    contracts()->recordTravelLeg($user);

    expect($medium->fresh()->progress)->toBe(100)
        ->and($travel->fresh()->progress)->toBe(1)
        ->and($medium->fresh()->completed_at)->toBeNull();
});

test('finishing all three extends the streak, and missing a day resets it', function () {
    $user = User::factory()->create(['scrip' => 0]);
    config(['contracts.easy.cycles' => 1]);

    Carbon::setTestNow('2026-11-10 12:00:00');
    finishAllContracts($user);
    expect($user->fresh()->contract_streak)->toBe(1);

    Carbon::setTestNow('2026-11-11 12:00:00');
    $lines = finishAllContracts($user);
    expect($user->fresh()->contract_streak)->toBe(2)
        ->and(implode(' ', $lines))->toContain('day 2 of your streak, +50 bonus scrip');

    Carbon::setTestNow('2026-11-12 12:00:00');
    expect(contracts()->streakFor($user->fresh()))->toBe(2);

    Carbon::setTestNow('2026-11-13 12:00:00');
    expect(contracts()->streakFor($user->fresh()))->toBe(0);
    finishAllContracts($user);
    expect($user->fresh()->contract_streak)->toBe(1);

    Carbon::setTestNow();
});

test('progress past the target pays nothing more', function () {
    $user = User::factory()->create(['scrip' => 0]);
    contracts()->forToday($user);

    contracts()->recordBazaarSale($user, 1000);
    $scripAfterFirst = $user->fresh()->scrip;
    contracts()->recordBazaarSale($user, 1000);

    expect($user->fresh()->scrip)->toBe($scripAfterFirst)
        ->and(DailyContract::query()->where('kind', DailyContract::KIND_BAZAAR_SCRIP)->value('progress'))->toBe((int) config('contracts.medium.bazaar_scrip'));
});

test('the jobs tab shows the contracts, and a finished one raises the alert', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('pda-tabs.show', 'contracts'))
        ->assertOk()
        ->assertSee('data-test="daily-contracts"', false)
        ->assertSee('Sell '.config('contracts.medium.bazaar_scrip').' scrip of goods at any bazaar');

    app(TrackPdaAlerts::class)->markSeen($user->fresh(), 'contracts');
    expect(app(TrackPdaAlerts::class)->counts($user->fresh())['contracts'])->toBe(0);

    contracts()->recordBazaarSale($user, 1000);

    expect(app(TrackPdaAlerts::class)->counts($user->fresh())['contracts'])->toBe(1);
});
