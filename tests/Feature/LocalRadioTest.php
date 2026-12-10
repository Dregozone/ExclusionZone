<?php

use App\Actions\Game\TrackPdaAlerts;
use App\Events\RadioMessageHidden;
use App\Events\RadioMessageSent;
use App\Livewire\RadioChat;
use App\Livewire\RadioHistory;
use App\Models\City;
use App\Models\RadioMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserMute;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

function survivorIn(string $cityName, array $attributes = []): User
{
    $user = User::factory()->create(['last_active_at' => now(), ...$attributes]);
    $user->location->update(['city_id' => City::query()->where('city', $cityName)->value('id')]);

    return $user->fresh();
}

function makeModerator(User $user): User
{
    $user->role()->associate(Role::query()->where('key', 'moderator')->firstOrFail())->save();

    return $user->fresh();
}

function cityId(string $cityName): int
{
    return City::query()->where('city', $cityName)->value('id');
}

test('a local transmission goes out on the city channel and only survivors there hear it', function () {
    Event::fake([RadioMessageSent::class]);
    $sender = survivorIn('Kyiv', ['name' => 'Strelok']);
    $neighbour = survivorIn('Kyiv');
    $faraway = survivorIn('Warsaw');

    Livewire::actingAs($sender)
        ->test(RadioChat::class)
        ->call('tune', 'local')
        ->assertSet('channel', 'local')
        ->set('message', 'Anyone at the Kyiv trade stalls?')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Anyone at the Kyiv trade stalls?');

    $radioMessage = RadioMessage::query()->sole();

    expect($radioMessage->city_id)->toBe(cityId('Kyiv'));
    Event::assertDispatched(RadioMessageSent::class, fn (RadioMessageSent $event): bool => $event->broadcastOn()[0]->name === 'private-radio.city.'.cityId('Kyiv'));

    Livewire::actingAs($neighbour)->test(RadioChat::class)->call('tune', 'local')->assertSee('Anyone at the Kyiv trade stalls?');
    Livewire::actingAs($neighbour)->test(RadioChat::class)->assertDontSee('Anyone at the Kyiv trade stalls?');
    Livewire::actingAs($faraway)->test(RadioChat::class)->call('tune', 'local')->assertDontSee('Anyone at the Kyiv trade stalls?');
});

test('channel 7 messages stay off the local channel', function () {
    $user = survivorIn('Kyiv');
    RadioMessage::factory()->create(['body' => 'Global chatter']);

    Livewire::actingAs($user)->test(RadioChat::class)->assertSee('Global chatter')
        ->call('tune', 'local')->assertDontSee('Global chatter');
});

test('local channel authorisation follows where the survivor is standing', function () {
    $user = survivorIn('Kyiv');
    $authorise = Broadcast::driver()->getChannels()['radio.city.{cityId}'];

    expect($authorise($user, (string) cityId('Kyiv')))->toBeTrue()
        ->and($authorise($user, (string) cityId('Warsaw')))->toBeFalse();

    $user->location->update(['city_id' => cityId('Warsaw')]);

    expect($authorise($user->fresh(), (string) cityId('Kyiv')))->toBeFalse()
        ->and($authorise($user->fresh(), (string) cityId('Warsaw')))->toBeTrue();
});

test('rate limits and mutes cover the local channel too', function () {
    $user = survivorIn('Kyiv');
    UserMute::query()->create([
        'moderator_user_id' => User::factory()->asRole('moderator')->create()->id,
        'target_user_id' => $user->id,
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
    ]);

    Livewire::actingAs($user)
        ->test(RadioChat::class)
        ->call('tune', 'local')
        ->set('message', 'Let me talk')
        ->call('send')
        ->assertHasErrors('message');

    expect(RadioMessage::query()->count())->toBe(0);
});

test('hiding a local message tells that city channel', function () {
    Event::fake([RadioMessageHidden::class]);
    $moderator = makeModerator(survivorIn('Kyiv'));
    $message = RadioMessage::factory()->create(['city_id' => cityId('Kyiv')]);

    Livewire::actingAs($moderator)->test(RadioChat::class)->call('tune', 'local')->call('hideMessage', $message->id);

    expect($message->fresh()->hidden_at)->not->toBeNull();
    Event::assertDispatched(RadioMessageHidden::class, fn (RadioMessageHidden $event): bool => $event->broadcastOn()[0]->name === 'private-radio.city.'.cityId('Kyiv'));
});

test('the radio log filters by channel, and moderators can read every channel', function () {
    $user = survivorIn('Kyiv');
    RadioMessage::factory()->create(['body' => 'Channel seven news']);
    RadioMessage::factory()->create(['body' => 'Kyiv local news', 'city_id' => cityId('Kyiv')]);
    RadioMessage::factory()->create(['body' => 'Warsaw local news', 'city_id' => cityId('Warsaw')]);

    Livewire::actingAs($user)->test(RadioHistory::class)
        ->assertSee('Channel seven news')->assertDontSee('Kyiv local news')
        ->set('channel', 'local')
        ->assertSee('Kyiv local news')->assertDontSee('Channel seven news')->assertDontSee('Warsaw local news')
        ->set('channel', 'all')
        ->assertDontSee('Kyiv local news')->assertSee('Channel seven news');

    $moderator = makeModerator(survivorIn('Kyiv'));

    Livewire::actingAs($moderator)->test(RadioHistory::class)
        ->set('channel', 'all')
        ->assertSee('Channel seven news')->assertSee('Kyiv local news')->assertSee('Warsaw local news')
        ->assertSee('Warsaw local');
});

test('the radio alert counts only channels the survivor can hear', function () {
    $user = survivorIn('Kyiv');
    RadioMessage::factory()->create();
    RadioMessage::factory()->create(['city_id' => cityId('Kyiv')]);
    RadioMessage::factory()->create(['city_id' => cityId('Warsaw')]);

    expect(app(TrackPdaAlerts::class)->counts($user)['radio'])->toBe(2);
});

test('who\'s here lists recently active survivors in the same city only', function () {
    $user = survivorIn('Warsaw');
    $active = survivorIn('Warsaw', ['name' => 'Active Trader']);
    $idle = survivorIn('Warsaw', ['name' => 'Idle Sleeper', 'last_active_at' => now()->subMinutes(16)]);
    $elsewhere = survivorIn('Kyiv', ['name' => 'Kyiv Wanderer']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="whos-here"', false)
        ->assertSee('Active Trader')
        ->assertSee(route('survivors.show', $active))
        ->assertSee('data-test="whos-here-trade-'.$active->id.'"', false)
        ->assertDontSee('data-test="whos-here-'.$idle->id.'"', false)
        ->assertDontSee('data-test="whos-here-'.$elsewhere->id.'"', false)
        ->assertDontSee('data-test="whos-here-'.$user->id.'"', false);
});

test('who\'s here says so when nobody else is around', function () {
    $this->actingAs(survivorIn('Kyiv'))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="whos-here-empty"', false);
});
