<?php

namespace App\Livewire;

use App\Actions\Game\SendRadioMessage;
use App\Actions\Game\TrackPdaAlerts;
use App\Livewire\Concerns\ModeratesRadioMessages;
use App\Models\City;
use App\Models\Crew;
use App\Models\PremiumCosmetic;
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
     * Which channel the radio is tuned to: channel 7 ('global'), the city the survivor stands in ('local')
     * or their crew's private channel ('crew').
     */
    public string $channel = 'global';

    /**
     * Only listen on the radio channels when the player is allowed to join them. Moving to another
     * city reloads the city menu, which tunes the local channel to the new city.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        if (! $this->canUseRadio) {
            return [];
        }

        $channels = array_filter([
            RadioMessage::channelNameFor(null),
            $this->localCity === null ? null : RadioMessage::channelNameFor($this->localCity->id),
            $this->crew === null ? null : RadioMessage::crewChannelNameFor($this->crew->id),
        ]);

        return collect($channels)
            ->flatMap(fn (string $channel): array => [
                "echo-private:{$channel},RadioMessageSent" => 'refreshMessages',
                "echo-private:{$channel},RadioMessageHidden" => 'refreshMessages',
            ])
            ->all();
    }

    /**
     * The city whose local channel the survivor can hear.
     */
    #[Computed]
    public function localCity(): ?City
    {
        return $this->player()->location()->with('city:id,city')->first()?->city;
    }

    /**
     * The crew whose private channel the survivor can hear.
     */
    #[Computed]
    public function crew(): ?Crew
    {
        return $this->player()->crewMembership()->with('crew:id,name,tag')->first()?->crew;
    }

    public function tune(string $channel): void
    {
        $this->channel = match (true) {
            $channel === 'local' && $this->localCity !== null => 'local',
            $channel === 'crew' && $this->crew !== null => 'crew',
            default => 'global',
        };
        $this->resetErrorBag();
        unset($this->messages);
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

        $crewId = $this->tunedCrewId();

        return RadioMessage::query()
            ->visible()
            ->when(
                $crewId !== null,
                fn ($query) => $query->onCrewChannel($crewId),
                fn ($query) => $query->onChannel($this->tunedCityId()),
            )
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

        if ($this->transmit($sendRadioMessage, $this->message)) {
            $this->reset('message');
        }
    }

    /**
     * Emotes the survivor has unlocked as a supporter.
     *
     * @return Collection<int, PremiumCosmetic>
     */
    #[Computed]
    public function emotes(): Collection
    {
        return $this->player()->cosmetics()->where('cosmetic_type', 'radio_emote')->orderBy('name')->get();
    }

    public function sendEmote(int $cosmeticId, SendRadioMessage $sendRadioMessage): void
    {
        $this->resetErrorBag();
        $this->transmit($sendRadioMessage, '', PremiumCosmetic::query()->findOrFail($cosmeticId));
    }

    /**
     * Send on the tuned channel, showing a refusal under the send box. Returns whether it went out.
     */
    private function transmit(SendRadioMessage $sendRadioMessage, string $body, ?PremiumCosmetic $emote = null): bool
    {
        try {
            $sendRadioMessage($this->player(), $body, local: $this->tunedCityId() !== null, crew: $this->tunedCrewId() !== null, emote: $emote);
        } catch (AuthorizationException $exception) {
            $this->addError('message', $exception->getMessage());
            unset($this->activeMute);

            return false;
        }

        $this->refreshMessages();
        app(TrackPdaAlerts::class)->markSeen($this->player(), 'radio');

        return true;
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

    /**
     * The city of the local channel the radio is tuned to, or null on channel 7.
     */
    private function tunedCityId(): ?int
    {
        return $this->channel === 'local' ? $this->localCity?->id : null;
    }

    /**
     * The crew whose channel the radio is tuned to, or null on a public channel.
     */
    private function tunedCrewId(): ?int
    {
        return $this->channel === 'crew' ? $this->crew?->id : null;
    }

    private function player(): User
    {
        /** @var User */
        return auth()->user();
    }
}
