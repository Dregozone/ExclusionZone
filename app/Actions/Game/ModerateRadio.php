<?php

namespace App\Actions\Game;

use App\Events\RadioMessageHidden;
use App\FeedbackType;
use App\Models\FeedbackReport;
use App\Models\RadioMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeping channel 7 civil: moderators hide messages and mute senders, and any survivor can report a
 * message to the admin feedback inbox.
 */
class ModerateRadio
{
    public function __construct(public ApplyUserMute $applyUserMute) {}

    /**
     * Hide a message for everyone, recording who hid it.
     *
     * @throws AuthorizationException
     */
    public function hide(User $moderator, RadioMessage $radioMessage): void
    {
        if (! $moderator->canPerformTask('moderate_chat_messages')) {
            throw new AuthorizationException('Only moderators can hide radio messages.');
        }

        if ($radioMessage->hidden_at !== null) {
            return;
        }

        $radioMessage->forceFill(['hidden_at' => now(), 'hidden_by' => $moderator->id])->save();

        try {
            broadcast(new RadioMessageHidden($radioMessage));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Mute a message's sender for a while, with a reason they'll see on their radio.
     *
     * @throws AuthorizationException
     */
    public function muteSender(User $moderator, RadioMessage $radioMessage, int $durationMinutes, string $reason): void
    {
        if (! $moderator->canPerformTask('mute_user_temporary')) {
            throw new AuthorizationException('Only moderators can mute survivors.');
        }

        if (! array_key_exists($durationMinutes, config('radio.mute_durations'))) {
            throw new AuthorizationException('Pick one of the mute lengths.');
        }

        if (trim($reason) === '') {
            throw new AuthorizationException('Give a reason for the mute. The survivor will see it.');
        }

        $sender = $radioMessage->user;

        if ($sender === null || $sender->is($moderator)) {
            throw new AuthorizationException('You cannot mute that sender.');
        }

        ($this->applyUserMute)($moderator, $sender, $durationMinutes, Str::limit(trim($reason), 255, ''));
    }

    /**
     * Send a message to the admin feedback inbox, with its text, sender and a link to the day's radio log.
     *
     * @throws AuthorizationException
     */
    public function report(User $reporter, RadioMessage $radioMessage, ?string $note = null): FeedbackReport
    {
        if (! $reporter->canPerformTask('chat_send')) {
            throw new AuthorizationException('You cannot use the radio.');
        }

        if ($radioMessage->user_id === $reporter->id) {
            throw new AuthorizationException('You cannot report your own message.');
        }

        $existing = FeedbackReport::query()
            ->whereBelongsTo($reporter)
            ->where('radio_message_id', $radioMessage->id)
            ->first();

        if ($existing !== null) {
            throw new AuthorizationException('You already reported that message. The admins will look at it.');
        }

        $sender = $radioMessage->user;

        return $reporter->feedbackReports()->create([
            'type' => FeedbackType::RadioReport,
            'radio_message_id' => $radioMessage->id,
            'title' => Str::limit('Radio report: '.($sender?->name ?? 'unknown sender'), FeedbackReport::TITLE_MAX_LENGTH, ''),
            'details' => implode("\n", array_filter([
                'Message: "'.$radioMessage->body.'"',
                'Sender: '.($sender?->name ?? 'unknown').' (user #'.$radioMessage->user_id.')',
                'Sent: '.$radioMessage->created_at->format('d M Y, H:i'),
                'Radio log: '.route('radio.history'),
                filled($note) ? 'Reporter\'s note: '.Str::limit(trim($note), 500) : null,
            ])),
        ]);
    }
}
