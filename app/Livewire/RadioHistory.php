<?php

namespace App\Livewire;

use App\Livewire\Concerns\ModeratesRadioMessages;
use App\Models\City;
use App\Models\Crew;
use App\Models\RadioMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Radio Log')]
class RadioHistory extends Component
{
    use ModeratesRadioMessages;

    /**
     * Which channel the log shows: channel 7 ('global'), the survivor's own city ('local'), their crew ('crew'), or for
     * moderators every channel at once ('all') so local channels are moderated too.
     */
    #[Url]
    public string $channel = 'global';

    public function boot(): void
    {
        /** @var User|null $user */
        $user = auth()->user();

        abort_unless($user?->canPerformTask('chat_send'), 403);
    }

    /**
     * The channels this survivor may read, keyed by the value of $channel.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function channels(): array
    {
        return array_filter([
            'global' => 'Channel 7',
            'local' => $this->localCity === null ? null : 'Local · '.$this->localCity->city,
            'crew' => $this->crew === null ? null : 'Crew · ['.$this->crew->tag.']',
            'all' => $this->canHideMessages ? 'All channels' : null,
        ]);
    }

    #[Computed]
    public function crew(): ?Crew
    {
        return $this->moderator()->crewMembership()->with('crew:id,name,tag')->first()?->crew;
    }

    #[Computed]
    public function localCity(): ?City
    {
        return $this->moderator()->location()->with('city:id,city')->first()?->city;
    }

    /**
     * Every transmission sent since midnight, oldest first.
     *
     * @return Collection<int, RadioMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        $channel = array_key_exists($this->channel, $this->channels) ? $this->channel : 'global';

        return RadioMessage::query()
            ->visible()
            ->when($channel === 'crew', fn ($query) => $query->onCrewChannel($this->crew->id))
            ->when(! in_array($channel, ['all', 'crew'], true), fn ($query) => $query->onChannel($channel === 'local' ? $this->localCity?->id : null))
            ->with(['user:id,name,role_id,premium_active,display_title', 'city:id,city', 'crew:id,tag', ...array_map(fn (string $relation): string => "user.{$relation}", User::NAMEPLATE_RELATIONS)])
            ->where('created_at', '>=', today())
            ->oldest('id')
            ->get();
    }

    /**
     * Channel 7, plus the survivor's local channel. Moderators reading every channel refresh when they reload.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        return collect([
            RadioMessage::channelNameFor(null),
            $this->localCity === null ? null : RadioMessage::channelNameFor($this->localCity->id),
            $this->crew === null ? null : RadioMessage::crewChannelNameFor($this->crew->id),
        ])
            ->filter()
            ->flatMap(fn (string $channel): array => [
                "echo-private:{$channel},RadioMessageSent" => 'refreshMessages',
                "echo-private:{$channel},RadioMessageHidden" => 'refreshMessages',
            ])
            ->all();
    }

    public function refreshMessages(): void
    {
        unset($this->messages);
    }
}
