<?php

use App\Actions\Game\SendRadioMessage;
use App\Events\RadioMessageHidden;
use App\FeedbackType;
use App\Livewire\Admin\ManageFeedback;
use App\Livewire\RadioChat;
use App\Livewire\RadioHistory;
use App\Models\FeedbackReport;
use App\Models\RadioMessage;
use App\Models\User;
use App\Models\UserMute;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function radioMessageFrom(User $sender, string $body = 'Static on the line'): RadioMessage
{
    return RadioMessage::query()->create(['user_id' => $sender->id, 'body' => $body]);
}

test('moderators hide a message for everyone and the hide is recorded and broadcast', function () {
    Event::fake([RadioMessageHidden::class]);
    $moderator = User::factory()->asRole('moderator')->create();
    $message = radioMessageFrom(User::factory()->create(), 'Something nasty');

    Livewire::actingAs($moderator)->test(RadioChat::class)
        ->assertSee('data-test="radio-hide-'.$message->id.'"', false)
        ->call('hideMessage', $message->id)
        ->assertDontSee('Something nasty');

    expect($message->fresh()->hidden_at)->not->toBeNull()
        ->and($message->fresh()->hidden_by)->toBe($moderator->id);

    Event::assertDispatched(RadioMessageHidden::class);

    Livewire::actingAs(User::factory()->create())->test(RadioHistory::class)->assertDontSee('Something nasty');
});

test('ordinary survivors only get Report, and cannot hide or mute', function () {
    $user = User::factory()->create();
    $message = radioMessageFrom(User::factory()->create());

    Livewire::actingAs($user)->test(RadioChat::class)
        ->assertSee('data-test="radio-report-'.$message->id.'"', false)
        ->assertDontSee('data-test="radio-hide-'.$message->id.'"', false)
        ->assertDontSee('data-test="radio-mute-'.$message->id.'"', false)
        ->call('hideMessage', $message->id)
        ->call('muteSender', $message->id, 60, 'Because');

    expect($message->fresh()->hidden_at)->toBeNull()
        ->and(UserMute::query()->count())->toBe(0);
});

test('moderators mute a sender from a message, and the muted survivor sees why instead of the send box', function () {
    $moderator = User::factory()->asRole('moderator')->create();
    $sender = User::factory()->create();
    $message = radioMessageFrom($sender);

    Livewire::actingAs($moderator)->test(RadioChat::class)
        ->call('muteSender', $message->id, 60, 'Spamming the channel');

    $mute = UserMute::query()->sole();

    expect($mute->target_user_id)->toBe($sender->id)
        ->and($mute->moderator_user_id)->toBe($moderator->id)
        ->and($mute->reason)->toBe('Spamming the channel')
        ->and((int) round($mute->starts_at->diffInMinutes($mute->ends_at)))->toBe(60);

    Livewire::actingAs($sender)->test(RadioChat::class)
        ->assertSee('data-test="radio-muted"', false)
        ->assertSee('Reason: Spamming the channel')
        ->assertDontSee('Transmit on channel 7')
        ->set('message', 'Let me talk')
        ->call('send')
        ->assertHasErrors('message');

    expect(RadioMessage::query()->where('user_id', $sender->id)->count())->toBe(1);
});

test('a mute needs a listed length and a reason', function () {
    $moderator = User::factory()->asRole('moderator')->create();
    $message = radioMessageFrom(User::factory()->create());

    Livewire::actingAs($moderator)->test(RadioChat::class)
        ->call('muteSender', $message->id, 7, 'Odd length')
        ->call('muteSender', $message->id, 60, '   ');

    expect(UserMute::query()->count())->toBe(0);
});

test('survivors can send only a few messages a minute', function () {
    config(['radio.messages_per_minute' => 3]);
    $user = User::factory()->create();
    RateLimiter::clear('radio-messages:'.$user->id);

    $radio = Livewire::actingAs($user)->test(RadioChat::class);

    foreach (['one', 'two', 'three'] as $body) {
        $radio->set('message', $body)->call('send')->assertHasNoErrors();
    }

    $radio->set('message', 'four')->call('send')
        ->assertHasErrors('message')
        ->assertSee('Easy on the mic');

    expect(RadioMessage::query()->count())->toBe(3);

    $this->travel(61)->seconds();

    $radio->set('message', 'four')->call('send')->assertHasNoErrors();
});

test('the same message cannot be sent twice in a row within a minute', function () {
    $user = User::factory()->create();

    $radio = Livewire::actingAs($user)->test(RadioChat::class);
    $radio->set('message', 'Anyone out there?')->call('send')->assertHasNoErrors();
    $radio->set('message', 'Anyone out there?')->call('send')->assertHasErrors('message');

    $this->travel(61)->seconds();
    $radio->set('message', 'Anyone out there?')->call('send')->assertHasNoErrors();

    expect(RadioMessage::query()->count())->toBe(2);
});

test('a repeated message is still refused when padded with characters nobody can see', function (string $body) {
    $user = User::factory()->create();

    $radio = Livewire::actingAs($user)->test(RadioChat::class);
    $radio->set('message', 'Anyone out there?')->call('send')->assertHasNoErrors();
    $radio->set('message', $body)->call('send')
        ->assertHasErrors('message')
        ->assertSee('You just sent that');

    expect(RadioMessage::query()->count())->toBe(1);
})->with([
    'zero-width space' => "Any\u{200B}one out there?",
    'variation selector' => "Anyone out there?\u{FE0F}",
    'hangul filler' => "Anyone out there?\u{3164}",
    'no-break space' => "Anyone\u{00A0}out there?",
    'extra spaces' => 'Anyone   out there?',
]);

test('a message sent while another is still being stored counts towards the limit', function () {
    config(['radio.messages_per_minute' => 1]);
    $user = User::factory()->create();
    $overlappingError = null;

    RadioMessage::creating(function (RadioMessage $message) use ($user, &$overlappingError): void {
        if ($message->body === 'overlapping') {
            return;
        }

        try {
            app(SendRadioMessage::class)($user, 'overlapping');
        } catch (AuthorizationException $exception) {
            $overlappingError = $exception->getMessage();
        }
    });

    app(SendRadioMessage::class)($user, 'first');

    expect($overlappingError)->toContain('Easy on the mic')
        ->and(RadioMessage::query()->pluck('body')->all())->toBe(['first']);
});

test('reports land in the admin feedback inbox with the message, sender and a link', function () {
    $reporter = User::factory()->create();
    $sender = User::factory()->create(['name' => 'Loud Lev']);
    $message = radioMessageFrom($sender, 'Buy my scrap or else');

    Livewire::actingAs($reporter)->test(RadioChat::class)->call('reportMessage', $message->id);
    Livewire::actingAs($reporter)->test(RadioChat::class)->call('reportMessage', $message->id);

    $report = FeedbackReport::query()->sole();

    expect($report->type)->toBe(FeedbackType::RadioReport)
        ->and($report->radio_message_id)->toBe($message->id)
        ->and($report->title)->toBe('Radio report: Loud Lev')
        ->and($report->details)->toContain('Buy my scrap or else')
        ->toContain('Loud Lev (user #'.$sender->id.')')
        ->toContain(route('radio.history'));

    Livewire::actingAs(User::factory()->admin()->create())->test(ManageFeedback::class)
        ->assertSee('Radio report: Loud Lev')
        ->assertSee('Radio report');
});

test('survivors cannot report their own messages or pick radio reports on the feedback form', function () {
    $user = User::factory()->create();
    $own = radioMessageFrom($user);

    Livewire::actingAs($user)->test(RadioChat::class)
        ->assertDontSee('data-test="radio-report-'.$own->id.'"', false)
        ->call('reportMessage', $own->id);

    expect(FeedbackReport::query()->count())->toBe(0);
    expect(FeedbackType::submittable())->not->toContain(FeedbackType::RadioReport);
});
