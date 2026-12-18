<?php

use App\Actions\Game\FightBossContract;
use App\Actions\Game\FightEnemy;
use App\Livewire\Admin\ManageEnemies;
use App\Models\BossContract;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\RadioMessage;
use App\Models\User;
use App\Weather;
use Illuminate\Support\Lottery;
use Livewire\Livewire;

/**
 * A survivor in Kyiv whose every blow lands for exactly 5, against bosses that never hit back.
 */
function bossFighter(): User
{
    config([
        'combat.survivor.base_damage_min' => 4,
        'combat.survivor.base_damage_max' => 4,
        'combat.survivor.damage_per_skill_level' => 1,
        'combat.survivor.base_hit_chance_percent' => 100,
        'combat.survivor.hit_chance_percent_per_skill_level' => 0,
        'combat.hit_chance.minimum_percent' => 0,
        'combat.hit_chance.maximum_percent' => 100,
    ]);

    $user = User::factory()->create();
    $user->location->city->update(['weather' => Weather::Clear]);
    CityAction::query()->where('action_key', 'clear_the_ruins')->update(['base_duration_seconds' => 100, 'hunger_cost' => 0, 'fatigue_cost' => 0]);

    return $user->fresh();
}

/**
 * An open contract on a Kyiv boss that hits for nothing, with the given health and loot.
 *
 * @param  array<string, mixed>  $bossAttributes
 */
function kyivBossContract(int $health = 100, array $bossAttributes = []): BossContract
{
    $boss = Enemy::factory()->boss()->create([
        'name' => 'Test Behemoth',
        'health' => $health,
        'min_damage' => 0,
        'max_damage' => 0,
        'accuracy' => 0,
        'defence' => 0,
        'xp_reward' => 100,
        'loot' => [['item_key' => 'scrap_metal', 'chance_percent' => 100, 'quantity' => 8]],
        'rare_loot' => [],
        ...$bossAttributes,
    ]);

    return BossContract::factory()->for($boss, 'enemy')->create();
}

function joinBossFight(User $user, BossContract $contract): void
{
    test()->actingAs($user)->post(route('boss-contracts.join', $contract))->assertRedirect(route('dashboard'));
}

/**
 * Let the survivor's round timer run out and settle every loop that is due.
 */
function settleBossRound(User $user): void
{
    test()->travelTo($user->fresh('activeWork')->activeWork->available_at->addSecond());
    test()->artisan('work:advance-loops')->assertSuccessful();
}

function scrapCarried(User $user): ?int
{
    return $user->inventoryItems()->whereRelation('item', 'key', 'scrap_metal')->value('quantity');
}

test('every survivor fighting a boss wears down the same health pool', function () {
    $contract = kyivBossContract(health: 100);
    $nadia = bossFighter();
    $oleg = bossFighter();

    joinBossFight($nadia, $contract);
    joinBossFight($oleg, $contract);

    expect($nadia->fresh('activeWork')->activeWork->boss_contract_id)->toBe($contract->id);

    // One tick of the scheduler settles both survivors' rounds.
    settleBossRound($nadia);

    expect($contract->fresh()->health)->toBe(90)
        ->and($contract->contributions()->where('user_id', $nadia->id)->value('damage'))->toBe(5)
        ->and($contract->contributions()->where('user_id', $oleg->id)->value('damage'))->toBe(5)
        ->and($oleg->fresh('activeWork')->activeWork->last_cycle_summary)->toContain('It has 90/100 health left');
});

test('the kill pays everyone who hurt the boss once, split by their share of the damage', function () {
    $contract = kyivBossContract(health: 100);
    $nadia = bossFighter();
    $oleg = bossFighter();
    $contract->contributions()->create(['user_id' => $nadia->id, 'damage' => 70, 'rounds' => 14]);
    $contract->contributions()->create(['user_id' => $oleg->id, 'damage' => 25, 'rounds' => 5]);
    $contract->update(['health' => 5]);

    joinBossFight($nadia, $contract);
    settleBossRound($nadia);

    $contract->refresh();

    expect($contract->isDefeated())->toBeTrue()
        ->and($contract->rewarded_at)->not->toBeNull()
        ->and(scrapCarried($nadia))->toBe(6)
        ->and(scrapCarried($oleg))->toBe(2)
        ->and($contract->contributions()->where('user_id', $nadia->id)->value('xp_awarded'))->toBe(75)
        ->and($contract->contributions()->where('user_id', $oleg->id)->value('xp_awarded'))->toBe(25)
        ->and($nadia->fresh()->skillFor('combat_melee')->xp + $nadia->fresh()->skillFor('combat_melee')->level)->toBeGreaterThan(1)
        ->and($nadia->fresh()->activeWork)->toBeNull()
        ->and(RadioMessage::query()->where('is_announcement', true)->latest('id')->value('body'))->toContain('Test Behemoth has fallen in Kyiv');
});

test('every survivor who hurt the boss rolls its rare drops', function () {
    Lottery::alwaysWin();
    $contract = kyivBossContract(health: 5, bossAttributes: ['rare_loot' => [['item_key' => 'riot_vest', 'chance_percent' => 1, 'quantity' => 1]]]);
    $nadia = bossFighter();
    $oleg = bossFighter();
    $contract->contributions()->create(['user_id' => $oleg->id, 'damage' => 1]);

    joinBossFight($nadia, $contract);
    settleBossRound($nadia);
    foreach ([$nadia, $oleg] as $survivor) {
        expect($survivor->inventoryItems()->whereRelation('item', 'key', 'riot_vest')->value('quantity'))->toBe(1);
    }
});

test('a fallen boss is never paid out twice', function () {
    $contract = kyivBossContract(health: 5);
    $nadia = bossFighter();
    $oleg = bossFighter();

    joinBossFight($nadia, $contract);
    joinBossFight($oleg, $contract);

    // One tick: Nadia's blow brings it down, then Oleg's round finds it already fallen.
    settleBossRound($nadia);

    expect(scrapCarried($nadia))->toBe(8)
        ->and(scrapCarried($oleg))->toBeNull()
        ->and($oleg->fresh()->activeWork)->toBeNull()
        ->and($oleg->fresh()->last_work_report)->toContain('already down');

    expect(app(FightBossContract::class)->payOut($contract->fresh()))->toBe([])
        ->and(scrapCarried($nadia))->toBe(8)
        ->and($contract->contributions()->whereNotNull('rewarded_at')->count())->toBe(1);
});

test('a contract expires: nobody can join, fights in progress stop unpaid, and the radio says so', function () {
    $contract = kyivBossContract(health: 100);
    $nadia = bossFighter();
    joinBossFight($nadia, $contract);

    $this->travelTo($contract->ends_at->addMinute());
    $this->artisan('work:advance-loops')->assertSuccessful();

    expect($nadia->fresh()->activeWork)->toBeNull()
        ->and($nadia->fresh()->last_work_report)->toContain('ran out')
        ->and($contract->fresh()->hasExpired())->toBeTrue()
        ->and(scrapCarried($nadia))->toBeNull();

    $this->actingAs(bossFighter())
        ->post(route('boss-contracts.join', $contract))
        ->assertSessionHas('toast', fn (array $toast): bool => str_contains($toast['text'], 'is closed'));

    $this->artisan('boss-contracts:open')->assertSuccessful();

    expect($contract->fresh()->closed_at)->not->toBeNull()
        ->and(RadioMessage::query()->where('body', 'like', '%contract on the Test Behemoth in Kyiv has closed%')->exists())->toBeTrue();
});

test('the schedule opens a contract on a free boss and announces it on the radio', function () {
    Enemy::query()->where('is_boss', true)->delete();
    $boss = Enemy::factory()->boss()->create(['name' => 'Scheduled Brute']);

    $this->artisan('boss-contracts:open')->assertSuccessful();

    $contract = BossContract::query()->sole();

    expect($contract->enemy_id)->toBe($boss->id)
        ->and($contract->health)->toBe($boss->health)
        ->and($contract->ends_at->diffInHours($contract->starts_at, true))->toEqual((float) config('boss_contracts.duration_hours'))
        ->and(RadioMessage::query()->where('body', 'like', 'Combat contract: a Scheduled Brute has been sighted in Kyiv%')->exists())->toBeTrue();

    $this->artisan('boss-contracts:open')->assertSuccessful();
    expect(BossContract::query()->count())->toBe(1);
});

test('bosses never turn up in everyday fights', function () {
    Enemy::factory()->boss()->create(['level' => 1]);
    $action = CityAction::query()->where('action_key', 'clear_the_ruins')->firstOrFail();

    foreach (range(1, 20) as $roll) {
        expect(app(FightEnemy::class)->chooseEnemy($action)->is_boss)->toBeFalse();
    }
});

test('the city menu shows the kill board with the boss health and top contributors', function () {
    $contract = kyivBossContract(health: 100);
    $nadia = bossFighter();
    $contract->contributions()->create(['user_id' => $nadia->id, 'damage' => 40]);
    $contract->update(['health' => 60]);

    $this->actingAs($nadia)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="kill-board"', false)
        ->assertSee('Test Behemoth')
        ->assertSee('aria-valuenow="60"', false)
        ->assertSeeInOrder(['data-test="kill-board-top"', $nadia->name, '40'], false)
        ->assertSee('You have dealt 40 damage.');
});

test('admins flag bosses with rare drops and open and close their contracts', function () {
    $admin = User::factory()->admin()->create();
    $enemy = Enemy::factory()->create();

    Livewire::actingAs($admin)
        ->test(ManageEnemies::class)
        ->call('edit', $enemy->id)
        ->set('is_boss', true)
        ->set('health', 5000)
        ->call('addRareLoot')
        ->set('rare_loot.0.item_key', 'riot_vest')
        ->set('rare_loot.0.chance_percent', 5)
        ->call('save')
        ->assertHasNoErrors()
        ->set('contract_hours', 6)
        ->call('openContract', $enemy->id)
        ->assertHasNoErrors();

    $enemy->refresh();
    $contract = BossContract::query()->where('enemy_id', $enemy->id)->sole();

    expect($enemy->is_boss)->toBeTrue()
        ->and($enemy->health)->toBe(5000)
        ->and($enemy->rareLootTable())->toBe([['item_key' => 'riot_vest', 'chance_percent' => 5, 'quantity' => 1]])
        ->and($contract->isActive())->toBeTrue()
        ->and((int) round($contract->starts_at->diffInHours($contract->ends_at)))->toBe(6);

    Livewire::actingAs($admin)->test(ManageEnemies::class)->call('closeContract', $contract->id);

    expect($contract->fresh()->isActive())->toBeFalse();
});

test('ordinary enemies still cannot have boss-sized health', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(ManageEnemies::class)
        ->call('edit', Enemy::factory()->create()->id)
        ->set('health', 5000)
        ->call('save')
        ->assertHasErrors(['health' => 'max']);
});
