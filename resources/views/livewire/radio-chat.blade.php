<div class="flex h-full min-h-[300px] flex-col">
    <div class="flex shrink-0 items-center gap-2 border-b border-zinc-800/80 px-4 py-2">
        <div class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_rgba(52,211,153,0.85)]" aria-hidden="true"></div>
        @if ($this->canUseRadio && ($this->localCity || $this->crew))
            @php($radioChannels = array_filter([
                'global' => 'Ch 7',
                'local' => $this->localCity ? 'Local · '.$this->localCity->city : null,
                'crew' => $this->crew ? 'Crew · ['.$this->crew->tag.']' : null,
            ]))
            <div class="flex min-w-0 gap-1" role="tablist" aria-label="Radio channel">
                @foreach ($radioChannels as $key => $label)
                    <button
                        type="button"
                        role="tab"
                        wire:click="tune('{{ $key }}')"
                        aria-controls="radio-log"
                        aria-selected="{{ $channel === $key ? 'true' : 'false' }}"
                        @class([
                            'rounded-sm border px-2 py-1 font-mono text-[10px] uppercase tracking-[0.2em] transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500',
                            'shrink-0' => $key !== 'local',
                            'min-w-0 truncate' => $key === 'local',
                            'border-emerald-500/50 bg-emerald-900/30 text-emerald-300' => $channel === $key,
                            'border-zinc-800 text-zinc-500 hover:text-zinc-300' => $channel !== $key,
                        ])
                        data-test="radio-channel-{{ $key }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
        @else
            <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-500">Channel 7 · Exclusion Net</p>
        @endif
        @if ($this->canUseRadio)
            <a
                href="{{ route('radio.history', $channel === 'global' ? [] : ['channel' => $channel]) }}"
                target="_blank"
                rel="noopener"
                class="ml-auto flex shrink-0 items-center gap-1 rounded border border-zinc-800 px-2 py-1 font-mono text-[9px] uppercase tracking-wide text-zinc-400 transition-colors hover:border-emerald-500/40 hover:text-emerald-400 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500"
            >
                Today's log
                <span class="sr-only">(opens in a new tab)</span>
                <flux:icon.arrow-top-right-on-square variant="micro" class="size-3" aria-hidden="true" />
            </a>
        @endif
    </div>

    @if ($this->canUseRadio)
        <div
            x-data="{ scrollToLatest() { this.$el.scrollTop = this.$el.scrollHeight } }"
            x-init="scrollToLatest(); new MutationObserver(() => scrollToLatest()).observe($el, { childList: true, subtree: true })"
            x-intersect="scrollToLatest()"
            id="radio-log"
            class="min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain px-3 py-3 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-emerald-500"
            role="log"
            aria-label="Radio messages"
            aria-live="polite"
            tabindex="0"
        >
            @forelse ($this->messages as $radioMessage)
                <x-radio-message
                    wire:key="radio-message-{{ $radioMessage->id }}"
                    :message="$radioMessage"
                    :is-own="$radioMessage->user_id === auth()->id()"
                    :can-hide="$this->canHideMessages"
                    :can-mute="$this->canMuteSenders"
                />
            @empty
                <div class="flex h-full flex-col items-center justify-center py-10 text-center">
                    <p class="font-mono text-xs text-zinc-500">No transmissions detected.</p>
                    <p class="mt-1 font-mono text-xs text-zinc-500">
                        {{ match ($channel) {
                            'local' => 'Only survivors in '.$this->localCity?->city.' hear this channel.',
                            'crew' => 'Only your crew hears this channel.',
                            default => 'Key the mic to break radio silence.',
                        } }}
                    </p>
                </div>
            @endforelse
        </div>

        @if ($mute = $this->activeMute)
            <div class="shrink-0 border-t border-red-900/60 bg-red-950/30 p-3 text-center font-mono text-xs text-red-300" data-test="radio-muted">
                <p>You are muted on the radio until {{ $mute->endsAtLabel() }}.</p>
                @if ($mute->reason)
                    <p class="mt-1 text-red-200/80">Reason: {{ $mute->reason }}</p>
                @endif
            </div>
        @else
        <form wire:submit="send" class="shrink-0 border-t border-zinc-800/80 bg-zinc-900/50 p-2">
            @if ($this->emotes->isNotEmpty())
                <div class="mb-2 flex gap-1.5 overflow-x-auto" role="group" aria-label="Emotes">
                    @foreach ($this->emotes as $emote)
                        <button type="button" wire:key="emote-{{ $emote->id }}" wire:click="sendEmote({{ $emote->id }})" wire:loading.attr="disabled" title="{{ auth()->user()->name }} {{ $emote->description }}" class="shrink-0 rounded-sm border border-zinc-700 px-2 py-1 font-mono text-[10px] text-ez-phosphor transition-colors hover:border-emerald-500/60 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500" data-test="emote-{{ $emote->styleKey() }}">{{ $emote->name }}</button>
                    @endforeach
                </div>
            @endif
            <div class="flex items-center gap-2">
                <label for="radio-message" class="sr-only">Message</label>
                <input
                    id="radio-message"
                    type="text"
                    wire:model="message"
                    maxlength="{{ \App\Models\RadioMessage::MAX_LENGTH }}"
                    autocomplete="off"
                    placeholder="{{ match ($channel) {
                        'local' => 'Transmit to survivors in '.$this->localCity?->city.'…',
                        'crew' => 'Transmit to your crew…',
                        default => 'Transmit on channel 7…',
                    } }}"
                    class="min-w-0 flex-1 rounded-sm border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-sm text-ez-phosphor placeholder:text-zinc-500 focus:border-emerald-500/60 focus:outline-none focus:ring-1 focus:ring-emerald-500/60"
                />
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-ez-signal text-ez-signal-ink transition-colors hover:bg-emerald-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 disabled:opacity-50"
                    aria-label="Send message"
                >
                    <flux:icon.paper-airplane variant="micro" />
                </button>
            </div>
            @error('message')
                <p class="mt-1.5 px-2 font-mono text-[10px] text-red-400">{{ $message }}</p>
            @enderror
        </form>
        @endif
    @else
        <div class="flex flex-1 flex-col items-center justify-center p-6 text-center">
            <p class="font-mono text-xs text-zinc-500">{{ auth()->user()->denialReasonForTask('chat_send') }}</p>
        </div>
    @endif
</div>
