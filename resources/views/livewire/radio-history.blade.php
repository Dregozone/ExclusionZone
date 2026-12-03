<section
    x-data="{
        search: '',
        matches(text) {
            const term = this.search.trim().toLowerCase();

            return term === '' || text.includes(term);
        },
        get hasMatches() {
            this.search;

            return [...this.$root.querySelectorAll('[data-search]')].some(el => this.matches(el.dataset.search));
        },
    }"
    class="ez-panel mx-auto flex w-full max-w-3xl flex-col overflow-hidden"
>
    <div class="sticky top-0 z-10 space-y-2 border-b border-zinc-800/80 bg-zinc-900/95 px-4 py-3 backdrop-blur">
        <div class="flex items-center gap-2">
            <div class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_rgba(52,211,153,0.85)]" aria-hidden="true"></div>
            <h1 class="ez-label">Radio log · {{ today()->format('d M Y') }}</h1>
            <span class="ml-auto font-mono text-[10px] text-zinc-600">{{ trans_choice(':count transmission|:count transmissions', $this->messages->count()) }}</span>
        </div>
        @if (count($this->channels) > 1)
            <div class="flex flex-wrap gap-1" role="tablist" aria-label="Radio channel">
                @foreach ($this->channels as $key => $label)
                    <button
                        type="button"
                        role="tab"
                        wire:click="$set('channel', '{{ $key }}')"
                        aria-selected="{{ $channel === $key ? 'true' : 'false' }}"
                        @class([
                            'rounded-sm border px-2 py-1 font-mono text-[10px] uppercase tracking-[0.2em] transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500',
                            'border-emerald-500/50 bg-emerald-900/30 text-emerald-300' => $channel === $key,
                            'border-zinc-800 text-zinc-500 hover:text-zinc-300' => $channel !== $key,
                        ])
                        data-test="radio-log-channel-{{ $key }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
        @endif
        <label for="radio-search" class="sr-only">Search today's transmissions</label>
        <input
            id="radio-search"
            type="search"
            x-model="search"
            autofocus
            autocomplete="off"
            placeholder="Search callsigns or messages…"
            class="w-full rounded-sm border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-sm text-ez-phosphor placeholder:text-zinc-500 focus:border-emerald-500/60 focus:outline-none focus:ring-1 focus:ring-emerald-500/60"
        />
    </div>

    <div class="space-y-1.5 px-3 py-3">
        @forelse ($this->messages as $radioMessage)
            <div
                wire:key="radio-log-{{ $radioMessage->id }}"
                data-search="{{ Str::lower($radioMessage->user?->name.' '.$radioMessage->body) }}"
                x-show="matches($el.dataset.search)"
            >
                <x-radio-message
                    :message="$radioMessage"
                    :is-own="$radioMessage->user_id === auth()->id()"
                    :can-hide="$this->canHideMessages"
                    :can-mute="$this->canMuteSenders"
                    compact
                />
            </div>
        @empty
            <p class="py-10 text-center font-mono text-xs text-zinc-500">No transmissions logged today.</p>
        @endforelse

        @if ($this->messages->isNotEmpty())
            <p x-show="! hasMatches" x-cloak class="py-10 text-center font-mono text-xs text-zinc-500">
                No transmissions match "<span x-text="search"></span>".
            </p>
        @endif
    </div>
</section>
