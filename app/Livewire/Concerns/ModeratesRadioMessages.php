<?php

namespace App\Livewire\Concerns;

use App\Actions\Game\ModerateRadio;
use App\Models\RadioMessage;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Computed;

/**
 * Report, hide and mute controls for a Livewire component that lists radio messages.
 */
trait ModeratesRadioMessages
{
    #[Computed]
    public function canHideMessages(): bool
    {
        return $this->moderator()->canPerformTask('moderate_chat_messages');
    }

    #[Computed]
    public function canMuteSenders(): bool
    {
        return $this->moderator()->canPerformTask('mute_user_temporary');
    }

    public function hideMessage(int $radioMessageId, ModerateRadio $moderateRadio): void
    {
        $this->moderate(function () use ($radioMessageId, $moderateRadio): string {
            $moderateRadio->hide($this->moderator(), RadioMessage::query()->findOrFail($radioMessageId));

            return 'Message hidden for everyone.';
        });
    }

    public function muteSender(int $radioMessageId, int $durationMinutes, string $reason, ModerateRadio $moderateRadio): void
    {
        $this->moderate(function () use ($radioMessageId, $durationMinutes, $reason, $moderateRadio): string {
            $radioMessage = RadioMessage::query()->with('user')->findOrFail($radioMessageId);
            $moderateRadio->muteSender($this->moderator(), $radioMessage, $durationMinutes, $reason);

            return "{$radioMessage->user->name} is muted for ".config("radio.mute_durations.{$durationMinutes}").'.';
        });
    }

    public function reportMessage(int $radioMessageId, ModerateRadio $moderateRadio): void
    {
        $this->moderate(function () use ($radioMessageId, $moderateRadio): string {
            $moderateRadio->report($this->moderator(), RadioMessage::query()->with('user')->findOrFail($radioMessageId));

            return 'Thanks. The message was reported to the admins.';
        });
    }

    /**
     * @param  callable(): string  $action
     */
    private function moderate(callable $action): void
    {
        try {
            $status = $action();
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->messages);
        Flux::toast(variant: 'success', text: $status);
    }

    private function moderator(): User
    {
        /** @var User */
        return auth()->user();
    }
}
