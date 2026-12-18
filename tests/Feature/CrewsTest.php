<?php

use App\Actions\Game\ManageCrew;
use App\Actions\Game\TrackPdaAlerts;
use App\Actions\Game\UseCrewStash;
use App\Events\RadioMessageSent;
use App\Livewire\RadioChat;
use App\Models\City;
use App\Models\Crew;
use App\Models\CrewStashLog;
use App\Models\Item;
use App\Models\RadioMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/**
 * A survivor standing at the Warsaw trade post.
 */
function crewSurvivor(string $name, string $cityName = 'Warsaw'): User
{
    $user = User::factory()->create(['name' => $name, 'last_active_at' => now()]);
    $city = City::query()->where('city', $cityName)->firstOrFail();
    $user->location()->update(['country_id' => $city->country_id, 'city_id' => $city->id]);

    return $user->fresh();
}

/**
 * A crew led by $leader with the other survivors already aboard.
 */
function crewOf(User $leader, User ...$members): Crew
{
    $crew = app(ManageCrew::class)->create($leader, 'Night Shift', 'NGT');

    foreach ($members as $member) {
        app(ManageCrew::class)->accept($member, app(ManageCrew::class)->invite($leader, $member->name));
    }

    return $crew;
}

function carry(User $user, string $itemKey, int $quantity): Item
{
    $item = Item::query()->where('key', $itemKey)->firstOrFail();
    $user->inventoryItems()->updateOrCreate(['item_id' => $item->id], ['quantity' => $quantity]);

    return $item;
}

test('a crew holds at most the configured number of survivors', function () {
    config(['crews.max_members' => 3]);
    $leader = crewSurvivor('Strelok');
    $crew = crewOf($leader, crewSurvivor('Ghost'));
    $third = crewSurvivor('Fang');
    $fourth = crewSurvivor('Sidorovich');

    $lateInvite = app(ManageCrew::class)->invite($leader, $fourth->name);
    app(ManageCrew::class)->accept($third, app(ManageCrew::class)->invite($leader, $third->name));

    expect(fn () => app(ManageCrew::class)->accept($fourth, $lateInvite))->toThrow(AuthorizationException::class, 'Night Shift is full.')
        ->and(fn () => app(ManageCrew::class)->invite($leader, $fourth->name))->toThrow(AuthorizationException::class, 'Your crew is full.')
        ->and($crew->memberships()->count())->toBe(3)
        ->and($fourth->crewMembership()->exists())->toBeFalse();
});

test('only the leader can invite, kick, hand over and set limits, and a survivor joins one crew at a time', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $outsider = crewSurvivor('Fang');
    $manageCrew = app(ManageCrew::class);

    expect(fn () => $manageCrew->invite($member, $outsider->name))->toThrow(AuthorizationException::class, 'Only the crew leader can do that.')
        ->and(fn () => $manageCrew->kick($member, $leader))->toThrow(AuthorizationException::class, 'Only the crew leader can do that.')
        ->and(fn () => $manageCrew->setWithdrawalLimit($member, 1))->toThrow(AuthorizationException::class, 'Only the crew leader can do that.')
        ->and(fn () => $manageCrew->create($member, 'Splinter', 'SPL'))->toThrow(AuthorizationException::class)
        ->and(fn () => $manageCrew->leave($leader))->toThrow(AuthorizationException::class, 'Hand the lead to another member before you leave.');

    $otherCrew = $manageCrew->create($outsider, 'Day Shift', 'DAY');
    $poach = $otherCrew->invites()->create(['user_id' => $member->id, 'invited_by' => $outsider->id]);

    expect(fn () => $manageCrew->accept($member, $poach))->toThrow(AuthorizationException::class, 'You are already in a crew.')
        ->and(fn () => $manageCrew->accept($outsider, $poach))->toThrow(AuthorizationException::class, 'That invite is not for you.');

    $manageCrew->handOver($leader, $member);
    expect($crew->fresh()->isLedBy($member))->toBeTrue();

    $manageCrew->kick($member, $leader);
    expect($crew->hasMember($leader))->toBeFalse()
        ->and($crew->memberships()->count())->toBe(1);
});

test('crew names and tags are unique and tags are short and upper case', function () {
    $manageCrew = app(ManageCrew::class);
    $manageCrew->create(crewSurvivor('Strelok'), 'Night Shift', 'ngt');

    expect(Crew::query()->sole()->tag)->toBe('NGT')
        ->and(fn () => $manageCrew->create(crewSurvivor('Ghost'), 'Night Shift', 'OTH'))->toThrow(AuthorizationException::class)
        ->and(fn () => $manageCrew->create(crewSurvivor('Fang'), 'Other Crew', 'NGT'))->toThrow(AuthorizationException::class)
        ->and(fn () => $manageCrew->create(crewSurvivor('Wolf'), 'Third Crew', 'TOOLONG'))->toThrow(AuthorizationException::class, 'A crew tag is 2 to 5 letters or digits.');
});

test('crew transmissions go out on the crew channel and stay off channel 7', function () {
    Event::fake([RadioMessageSent::class]);
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost', 'Kyiv');
    $crew = crewOf($leader, $member);
    $outsider = crewSurvivor('Fang');

    Livewire::actingAs($leader)
        ->test(RadioChat::class)
        ->call('tune', 'crew')
        ->assertSet('channel', 'crew')
        ->set('message', 'Meet at the stash')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Meet at the stash');

    expect(RadioMessage::query()->sole()->crew_id)->toBe($crew->id);
    Event::assertDispatched(RadioMessageSent::class, fn (RadioMessageSent $event): bool => $event->broadcastOn()[0]->name === "private-radio.crew.{$crew->id}");

    Livewire::actingAs($member)->test(RadioChat::class)->call('tune', 'crew')->assertSee('Meet at the stash');
    Livewire::actingAs($member)->test(RadioChat::class)->assertDontSee('Meet at the stash');
    Livewire::actingAs($outsider)->test(RadioChat::class)->call('tune', 'crew')->assertSet('channel', 'global')->assertDontSee('Meet at the stash');
    Livewire::actingAs($outsider)->test(RadioChat::class)->call('tune', 'local')->assertDontSee('Meet at the stash');

    expect(app(TrackPdaAlerts::class)->counts($member)['radio'])->toBe(1)
        ->and(app(TrackPdaAlerts::class)->counts($outsider)['radio'])->toBe(0);
});

test('only members are authorised on a crew channel', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $outsider = crewSurvivor('Fang');
    $authorise = Broadcast::driver()->getChannels()['radio.crew.{crewId}'];

    expect($authorise($member, (string) $crew->id))->toBeTrue()
        ->and($authorise($outsider, (string) $crew->id))->toBeFalse();

    app(ManageCrew::class)->kick($leader, $member);

    expect($authorise($member->fresh(), (string) $crew->id))->toBeFalse();
});

test('the crew radio keeps the radio mute and rate limit', function () {
    config(['radio.messages_per_minute' => 1]);
    $leader = crewSurvivor('Strelok');
    crewOf($leader);

    Livewire::actingAs($leader)->test(RadioChat::class)
        ->call('tune', 'crew')
        ->set('message', 'One')->call('send')->assertHasNoErrors()
        ->set('message', 'Two')->call('send')->assertHasErrors('message');

    expect(RadioMessage::query()->count())->toBe(1);
});

test('items move between pack and stash at a trade post and every move is logged', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $bandage = carry($leader, 'bandage', 5);
    $useCrewStash = app(UseCrewStash::class);

    $useCrewStash->deposit($leader, $bandage, 3);
    $useCrewStash->withdraw($member, $bandage, 2);

    expect($leader->inventoryItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(2)
        ->and($member->inventoryItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(2)
        ->and($crew->stashItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(1)
        ->and($crew->stashLogs()->orderBy('id')->get(['user_id', 'direction', 'quantity'])->toArray())->toBe([
            ['user_id' => $leader->id, 'direction' => CrewStashLog::DEPOSIT, 'quantity' => 3],
            ['user_id' => $member->id, 'direction' => CrewStashLog::WITHDRAW, 'quantity' => 2],
        ]);

    expect(fn () => $useCrewStash->withdraw($member, $bandage, 5))->toThrow(AuthorizationException::class)
        ->and(fn () => $useCrewStash->deposit($leader, $bandage, 3))->toThrow(AuthorizationException::class)
        ->and($crew->stashItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(1)
        ->and($leader->inventoryItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(2)
        ->and($crew->stashLogs()->count())->toBe(2);
});

test('the stash is only reachable at a trade post and refuses quest items', function () {
    $leader = crewSurvivor('Strelok');
    crewOf($leader);
    $bandage = carry($leader, 'bandage', 1);
    City::query()->whereKey($leader->location->city_id)->update(['has_trade_post' => false]);

    expect(fn () => app(UseCrewStash::class)->deposit($leader->fresh(), $bandage, 1))
        ->toThrow(AuthorizationException::class, 'The crew stash is kept at trade posts.');

    City::query()->whereKey($leader->location->city_id)->update(['has_trade_post' => true]);
    $questItem = carry($leader, 'bandage', 1);
    $questItem->forceFill(['is_quest_item' => true])->save();

    expect(fn () => app(UseCrewStash::class)->deposit($leader->fresh(), $questItem, 1))->toThrow(AuthorizationException::class);
});

test('the leader limits how much each member takes a day, but not themselves', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $bandage = carry($leader, 'bandage', 10);
    $useCrewStash = app(UseCrewStash::class);
    $useCrewStash->deposit($leader, $bandage, 10);
    app(ManageCrew::class)->setWithdrawalLimit($leader, 3);

    $useCrewStash->withdraw($member, $bandage, 2);

    expect(fn () => $useCrewStash->withdraw($member, $bandage, 2))->toThrow(AuthorizationException::class, 'take 1 more item today');

    $useCrewStash->withdraw($leader, $bandage, 5);

    $this->travel(25)->hours();
    $useCrewStash->withdraw($member, $bandage, 3);

    expect($crew->stashItems()->where('item_id', $bandage->id)->exists())->toBeFalse()
        ->and($member->inventoryItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(5);
});

test('leaving or being kicked never touches the stash, and the last survivor cannot disband with items inside', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $bandage = carry($member, 'bandage', 4);
    app(UseCrewStash::class)->deposit($member, $bandage, 4);

    app(ManageCrew::class)->leave($member);

    expect($crew->stashItems()->where('item_id', $bandage->id)->value('quantity'))->toBe(4)
        ->and($member->inventoryItems()->where('item_id', $bandage->id)->exists())->toBeFalse()
        ->and(fn () => app(ManageCrew::class)->leave($leader))->toThrow(AuthorizationException::class, 'Empty the crew stash');

    app(UseCrewStash::class)->withdraw($leader, $bandage, 4);
    app(ManageCrew::class)->leave($leader);

    expect(Crew::query()->exists())->toBeFalse();
});

test('a deleted leader hands the crew to the longest-serving member', function () {
    $leader = crewSurvivor('Strelok');
    $first = crewSurvivor('Ghost');
    $crew = crewOf($leader, $first, crewSurvivor('Fang'));

    $leader->delete();

    expect($crew->fresh()->leader_id)->toBe($first->id)
        ->and($crew->memberships()->count())->toBe(2);
});

test('invites are answered from the PDA and the crew tag shows beside names', function () {
    $leader = crewSurvivor('Strelok');
    $crew = crewOf($leader);
    $recruit = crewSurvivor('Ghost');
    $invite = app(ManageCrew::class)->invite($leader, 'Ghost');

    expect(app(TrackPdaAlerts::class)->counts($recruit)['crew'])->toBe(1);

    $this->actingAs($recruit)->get(route('pda-tabs.show', 'crew'))
        ->assertOk()
        ->assertSeeText('[NGT] Night Shift')
        ->assertSee(route('crew-invites.accept', $invite));

    $this->actingAs($recruit)->postJson(route('crew-invites.accept', $invite))->assertOk();

    expect($crew->hasMember($recruit))->toBeTrue()
        ->and(app(TrackPdaAlerts::class)->counts($recruit)['crew'])->toBe(0);

    RadioMessage::factory()->for($recruit)->create(['body' => 'Hello crew']);

    Livewire::actingAs($leader)->test(RadioChat::class)->assertSeeHtml('data-test="crew-tag"')->assertSee('[NGT]');
});

test('the crew page shows members and combined skills to anyone and the stash only to members', function () {
    $leader = crewSurvivor('Strelok');
    $member = crewSurvivor('Ghost');
    $crew = crewOf($leader, $member);
    $leader->skillFor('barter')->update(['level' => 7]);
    $member->skillFor('barter')->update(['level' => 3]);
    $outsider = crewSurvivor('Fang');

    $this->actingAs($outsider)->get(route('crews.show', $crew))
        ->assertOk()
        ->assertSee('Strelok')
        ->assertSee('Ghost')
        ->assertSee('best 7')
        ->assertDontSee('Crew stash');

    $this->actingAs($member)->get(route('crew.mine'))
        ->assertOk()
        ->assertSee('Crew stash')
        ->assertSee('Stash log');
});

test('a survivor founds a crew from the crew page', function () {
    $founder = crewSurvivor('Strelok');

    Livewire::actingAs($founder)
        ->test('pages::crew')
        ->set('name', 'Night Shift')
        ->set('tag', 'ngt')
        ->call('found')
        ->assertHasNoErrors()
        ->assertSee('[NGT]');

    expect(Crew::query()->sole()->isLedBy($founder))->toBeTrue();
});
