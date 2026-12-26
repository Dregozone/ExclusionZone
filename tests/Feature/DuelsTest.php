<?php

use App\Actions\Game\ChallengeToDuel;
use App\Actions\Game\FightDuel;
use App\Actions\Game\TrackPdaAlerts;
use App\DuelStatus;
use App\Events\DuelUpdated;
use App\Livewire\DuelBoard;
use App\Livewire\Settings\Profile;
use App\Livewire\TradeBoard;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Duel;
use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/**
 * Every blow lands and nothing is blocked, so the survivor with the higher combat level always wins.
 */
beforeEach(function () {
    config([
        'combat.survivor.base_damage_min' => 4,
        'combat.survivor.base_damage_max' => 4,
        'combat.survivor.damage_per_skill_level' => 1,
        'combat.survivor.blocked_percent_per_skill_level' => 0,
        'combat.survivor.base_hit_chance_percent' => 100,
        'combat.survivor.hit_chance_percent_per_skill_level' => 0,
        'combat.survivor.evasion_percent_per_skill_level' => 0,
        'combat.hit_chance.maximum_percent' => 100,
    ]);
});

function duellist(string $name, int $meleeLevel = 1, array $attributes = [], string $cityName = 'Warsaw'): User
{
    $user = User::factory()->create(['name' => $name]);
    $user->forceFill($attributes)->save();
    $city = City::query()->where('city', $cityName)->firstOrFail();
    $user->location()->update(['country_id' => $city->country_id, 'city_id' => $city->id]);
    $user->skillFor('combat_melee')->update(['level' => $meleeLevel]);

    return $user->fresh();
}

function duelRequest(User $challenger, User $opponent, array $attributes = []): Duel
{
    return Duel::factory()->create([
        'challenger_id' => $challenger->id,
        'opponent_id' => $opponent->id,
        'city_id' => $challenger->location->city_id,
        ...$attributes,
    ]);
}

test('a survivor can challenge another at the same trade post, who accepts and fights', function () {
    Event::fake([DuelUpdated::class]);
    $sasha = duellist('Sasha', 40);
    $niko = duellist('Niko');

    Livewire::actingAs($sasha)->test(DuelBoard::class)
        ->assertSee('Niko')
        ->call('challenge', $niko->id)
        ->assertSee('Waiting for');

    $duel = Duel::query()->sole();
    Livewire::actingAs($niko)->test(TradeBoard::class)->assertSee('(1)');
    Livewire::actingAs($niko)->test(DuelBoard::class)
        ->assertSee('challenges you to a duel')
        ->call('accept', $duel->id)
        ->assertDispatched('duels-changed')
        ->assertSee('against Sasha')
        ->assertSee('-16');

    expect($duel->fresh())
        ->status->toBe(DuelStatus::Fought)
        ->winner_id->toBe($sasha->id)
        ->opponent_health->toBe(0)
        ->and($sasha->fresh())->duel_rating->toBe(1016)->duels_won->toBe(1)->recovering_until->toBeNull()
        ->and($niko->fresh())->duel_rating->toBe(984)->duels_lost->toBe(1);
    Event::assertDispatchedTimes(DuelUpdated::class, 2);
});

test('duel changes are broadcast on both survivors private channels', function () {
    $duel = Duel::factory()->create();

    $event = new DuelUpdated($duel);

    expect(collect($event->broadcastOn())->pluck('name')->all())->toBe([
        'private-App.Models.User.'.$duel->challenger_id,
        'private-App.Models.User.'.$duel->opponent_id,
    ])->and($event->broadcastWith())->toBe(['id' => $duel->id, 'status' => 'pending']);
});

test('losing costs no health, items or scrip, only a short recovery', function () {
    $winner = duellist('Sasha', 40);
    $loser = duellist('Niko', attributes: ['health' => 60, 'scrip' => 77]);
    $item = Item::factory()->create();
    $loser->inventoryItems()->create(['item_id' => $item->id, 'quantity' => 5]);

    app(FightDuel::class)($loser, duelRequest($winner, $loser));

    $loser->refresh();
    expect($loser)->health->toBe(60)->scrip->toBe(77)
        ->and($loser->inventoryItems()->where('item_id', $item->id)->value('quantity'))->toBe(5)
        ->and($loser->recoveryRestriction())->not->toBeNull()
        ->and(now()->diffInMinutes($loser->recovering_until))->toBeGreaterThan(2)->toBeLessThanOrEqual(3);
});

test('a held weapon decides a duel between equal survivors', function () {
    $armed = duellist('Sasha');
    $unarmed = duellist('Niko');
    $weapon = Item::factory()->create(['equip_slot' => 'arm', 'attack_bonus' => 30]);
    $armed->equipment()->create(['item_id' => $weapon->id, 'slot' => 'right_arm']);

    expect(app(FightDuel::class)($unarmed, duelRequest($armed, $unarmed))->winner_id)->toBe($armed->id);
});

test('a duel nobody can win is a draw and sends nobody to recover', function () {
    config(['combat.survivor.base_hit_chance_percent' => 0, 'combat.hit_chance.minimum_percent' => 0]);
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');

    $duel = app(FightDuel::class)($niko, duelRequest($sasha, $niko));

    expect($duel)->winner_id->toBeNull()
        ->and($duel->resultFor($sasha))->toBe('drew')
        ->and($sasha->fresh())->duels_drawn->toBe(1)->duel_rating->toBe(1000)->recovering_until->toBeNull()
        ->and($niko->fresh())->recovering_until->toBeNull();
});

test('beating a higher rated survivor is worth more', function () {
    $underdog = duellist('Sasha', 40, ['duel_rating' => 1000]);
    $favourite = duellist('Niko', 1, ['duel_rating' => 1400]);

    $duel = app(FightDuel::class)($favourite, duelRequest($underdog, $favourite));

    expect($duel)->challenger_rating_change->toBe(29)->opponent_rating_change->toBe(-29);
});

test('only the first few duels a day between the same two survivors move ratings', function () {
    $sasha = duellist('Sasha', 40);
    $niko = duellist('Niko');
    Duel::factory()->count(2)->fought()->create(['challenger_id' => $sasha->id, 'opponent_id' => $niko->id]);
    Duel::factory()->fought()->create(['challenger_id' => $niko->id, 'opponent_id' => $sasha->id]);

    $duel = app(FightDuel::class)($niko, duelRequest($sasha, $niko));

    expect($duel)->is_rated->toBeFalse()->winner_id->toBe($sasha->id)
        ->and($sasha->fresh())->duel_rating->toBe(1000)->duels_won->toBe(0);

    $this->travel(25)->hours();

    expect(app(FightDuel::class)($niko, duelRequest($sasha, $niko))->is_rated)->toBeTrue();
});

test('a challenge is refused', function (Closure $arrange, string $reason) {
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');
    $arrange($sasha, $niko);

    expect(fn () => app(ChallengeToDuel::class)($sasha->fresh(), $niko->fresh()))->toThrow(AuthorizationException::class, $reason);
})->with([
    'to someone who takes no requests' => [fn (User $sasha, User $niko) => $niko->forceFill(['accepts_duels' => false])->save(), 'Niko does not take duel requests.'],
    'to someone in another city' => [fn (User $sasha, User $niko) => $niko->location()->update(['city_id' => City::query()->where('city', 'Kyiv')->value('id')]), 'Niko is not at the Warsaw trade post.'],
    'away from a trade post' => [fn () => City::query()->where('city', 'Warsaw')->update(['has_trade_post' => false]), 'Duels are only fought at trade posts.'],
    'while recovering' => [fn (User $sasha) => $sasha->forceFill(['recovering_until' => now()->addMinutes(5)])->save(), 'You are still recovering.'],
    'while badly hurt' => [fn (User $sasha) => $sasha->forceFill(['health' => 20])->save(), 'You are too hurt to fight.'],
    'with a request already out' => [fn (User $sasha) => duelRequest($sasha, duellist('Ola')), 'You already have a duel request out.'],
    'to someone who already challenged them' => [fn (User $sasha, User $niko) => duelRequest($niko, $sasha), 'Niko has already challenged you.'],
    'soon after being turned down' => [fn (User $sasha, User $niko) => duelRequest($sasha, $niko, ['status' => DuelStatus::Declined]), 'Niko turned you down not long ago.'],
]);

test('a survivor cannot challenge themselves', function () {
    $sasha = duellist('Sasha');

    expect(fn () => app(ChallengeToDuel::class)($sasha, $sasha))->toThrow(AuthorizationException::class, 'You cannot duel yourself.');
});

test('a duel cannot start while either survivor is busy working', function (string $busySide, string $reason) {
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');
    $duel = duelRequest($sasha, $niko);
    $action = CityAction::query()->firstOrFail();
    ($busySide === 'challenger' ? $sasha : $niko)->activeWork()->create([
        'work_type' => 'city_action',
        'city_action_id' => $action->id,
        'available_at' => now()->addHour(),
        'duration_seconds' => 3600,
    ]);

    expect(fn () => app(FightDuel::class)($niko, $duel))->toThrow(AuthorizationException::class, $reason)
        ->and($duel->fresh()->status)->toBe(DuelStatus::Pending);
})->with([
    'challenger' => ['challenger', 'Sasha is not free to fight right now.'],
    'opponent' => ['opponent', 'Finish or cancel your current work or travel before you duel.'],
]);

test('a request lapses when it is not answered in time', function () {
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');
    $duel = app(ChallengeToDuel::class)($sasha, $niko);

    $this->travel(6)->minutes();

    expect(fn () => app(FightDuel::class)($niko, $duel))->toThrow(AuthorizationException::class, 'no longer waiting')
        ->and(app(ChallengeToDuel::class)($sasha, $niko)->isAwaitingAnswer())->toBeTrue();
});

test('only the challenged survivor can accept, and strangers cannot touch a duel', function () {
    $sasha = duellist('Sasha');
    $duel = duelRequest($sasha, duellist('Niko'));

    Livewire::actingAs($sasha)->test(DuelBoard::class)->call('accept', $duel->id);
    expect($duel->fresh()->status)->toBe(DuelStatus::Pending);

    Livewire::actingAs(duellist('Ola'))->test(DuelBoard::class)->call('turnDown', $duel->id)->assertNotFound();
    expect($duel->fresh()->status)->toBe(DuelStatus::Pending);
});

test('the challenger withdraws a request and the opponent declines one', function () {
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');
    $withdrawn = duelRequest($sasha, $niko);
    Livewire::actingAs($sasha)->test(DuelBoard::class)->call('turnDown', $withdrawn->id);
    $declined = duelRequest($sasha, $niko);
    Livewire::actingAs($niko)->test(DuelBoard::class)->call('turnDown', $declined->id);

    expect($withdrawn->fresh()->status)->toBe(DuelStatus::Withdrawn)
        ->and($declined->fresh()->status)->toBe(DuelStatus::Declined);
});

test('turning off duel requests hides the survivor and declines requests waiting for them', function () {
    $sasha = duellist('Sasha');
    $niko = duellist('Niko');
    $duel = duelRequest($sasha, $niko);

    Livewire::actingAs($niko)->test(Profile::class)->assertSet('acceptsDuels', true)->set('acceptsDuels', false);

    expect($niko->fresh()->accepts_duels)->toBeFalse()
        ->and($duel->fresh()->status)->toBe(DuelStatus::Declined);
    Livewire::actingAs($sasha)->test(DuelBoard::class)->assertDontSee('Niko');
});

test('a waiting challenge and a fought one raise the trade alert until it is opened', function () {
    $sasha = duellist('Sasha', 40);
    $niko = duellist('Niko');
    $alerts = app(TrackPdaAlerts::class);
    $this->travel(1)->minutes();
    $duel = app(ChallengeToDuel::class)($sasha, $niko);

    expect($alerts->counts($niko)['trade'])->toBe(1)
        ->and($alerts->counts($sasha)['trade'])->toBe(0);

    app(FightDuel::class)($niko, $duel);
    expect($alerts->counts($sasha)['trade'])->toBe(1);

    $this->travel(1)->minutes();
    $alerts->markSeen($sasha, 'trade');
    expect($alerts->counts($sasha)['trade'])->toBe(0);
});

test('the duel ladder ranks survivors who fought a rated duel, and profiles show their record', function () {
    $second = duellist('Second', attributes: ['duel_rating' => 1050, 'duels_won' => 4]);
    duellist('First', attributes: ['duel_rating' => 1200, 'duels_won' => 9]);
    duellist('Bystander');

    $this->actingAs($second)->get(route('high-scores', ['board' => 'duels']))
        ->assertOk()
        ->assertSeeInOrder(['Your rank', '#2', 'Duel rating', 'First', '1,200', 'Second', '1,050'])
        ->assertDontSee('Bystander');
    $this->get(route('survivors.show', $second))->assertSee('4 won');
});
