<?php

namespace App\Livewire;

use App\Actions\Game\SendRadioMessage;
use App\Actions\Game\TrackPdaAlerts;
use App\Livewire\Concerns\ModeratesRadioMessages;
use App\Models\RadioMessage;
use App\Models\User;
use App\Models\UserMute;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class RadioChat extends Component
{
    use ModeratesRadioMessages;

    public const RECENT_MESSAGE_LIMIT = 20;

    public string $message = '';

    /**
     * Only listen on the radio channel when the player is allowed to join it.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        return $this->canUseRadio
            ? [
                'echo-private:radio,RadioMessageSent' => 'refreshMessages',
                'echo-private:radio,RadioMessageHidden' => 'refreshMessages',
            ]
            : [];
    }

    #[Computed]
    public function canUseRadio(): bool
    {
        return $this->player()->canPerformTask('chat_send');
    }

    /**
     * The mute keeping the survivor off the air right now, if any: the radio shows it instead of the send box.
     */
    #[Computed]
    public function activeMute(): ?UserMute
    {
        return $this->player()->activeMutes()->latest('ends_at')->first();
    }

    /**
     * The most recent transmissions, oldest first so the newest sits at the bottom.
     *
     * @return Collection<int, RadioMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        if (! $this->canUseRadio) {
            return collect();
        }

        return RadioMessage::query()
            ->visible()
            ->with(['user:id,name,role_id,premium_active,display_title', ...array_map(fn (string $relation): string => "user.{$relation}", User::NAMEPLATE_RELATIONS)])
            ->latest('id')
            ->limit(self::RECENT_MESSAGE_LIMIT)
            ->get()
            ->reverse()
            ->values();
    }

    public function send(SendRadioMessage $sendRadioMessage): void
    {
        $this->validate([
            'message' => ['required', 'string', 'max:'.RadioMessage::MAX_LENGTH],
        ]);

        try {
            $sendRadioMessage($this->player(), $this->message);
        } catch (AuthorizationException $exception) {
            $this->addError('message', $exception->getMessage());
            unset($this->activeMute);

            return;
        }

        $this->reset('message');
        $this->refreshMessages();
        app(TrackPdaAlerts::class)->markSeen($this->player(), 'radio');
    }

    /**
     * The radio tab is open on the PDA, so every message so far has been seen.
     */
    #[On('pda-tab-seen')]
    public function markSeen(string $tab): void
    {
        if ($tab === 'radio' && $this->canUseRadio) {
            app(TrackPdaAlerts::class)->markSeen($this->player(), 'radio');
        }
    }

    public function refreshMessages(): void
    {
        unset($this->messages);
    }

    private function player(): User
    {
        /** @var User */
        return auth()->user();
    }
}
