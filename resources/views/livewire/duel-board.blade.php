@php
    $me = auth()->user();
    $denial = $me->denialReasonForTask('combat_initiate');
    $isWaiting = $this->outgoingRequest !== null || $this->incomingRequests->isNotEmpty();
@endphp

{{-- While a request is waiting, check now and then so a lapsed or answered one doesn't linger without live broadcasting. --}}
<div class="space-y-4" @if ($isWaiting) wire:poll.15s="refreshDuels" @endif>
    @if ($denial)
        <p class="py-10 text-center font-mono text-xs text-zinc-500">{{ $denial }}</p>
    @else
        <dl class="grid grid-cols-2 gap-2 text-center" data-test="duel-record">
            <div class="rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2">
                <dt class="font-mono text-[10px] uppercase tracking-wide text-zinc-500">Rating</dt>
                <dd class="font-mono text-lg text-emerald-400">{{ number_format($me->duel_rating) }}</dd>
            </div>
            <div class="rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2">
                <dt class="font-mono text-[10px] uppercase tracking-wide text-zinc-500">Won · lost · drawn</dt>
                <dd class="font-mono text-lg text-zinc-200">{{ $me->duels_won }} · {{ $me->duels_lost }} · {{ $me->duels_drawn }}</dd>
            </div>
        </dl>

        @if ($isWaiting)
            <div class="space-y-2">
                <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-500">Duel requests</p>
                @foreach ($this->incomingRequests as $request)
                    <div wire:key="duel-request-{{ $request->id }}" class="space-y-2 rounded-lg border border-orange-900/60 bg-orange-950/20 px-3 py-2">
                        <p class="text-sm text-zinc-200"><x-survivor-name :user="$request->challenger" /> challenges you to a duel</p>
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-mono text-[10px] text-zinc-500">Rating {{ $request->challenger->duel_rating }} · lapses {{ $request->expires_at->diffForHumans() }}</p>
                            <div class="flex shrink-0 gap-1">
                                <flux:button wire:click="accept({{ $request->id }})" size="xs" variant="primary" data-test="duel-accept-{{ $request->id }}">Fight</flux:button>
                                <flux:button wire:click="turnDown({{ $request->id }})" size="xs" variant="ghost" data-test="duel-decline-{{ $request->id }}">Decline</flux:button>
                            </div>
                        </div>
                    </div>
                @endforeach
                @if ($this->outgoingRequest)
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2">
                        <p class="min-w-0 truncate text-sm text-zinc-400">Waiting for <x-survivor-name :user="$this->outgoingRequest->opponent" />…</p>
                        <flux:button wire:click="turnDown({{ $this->outgoingRequest->id }})" size="xs" variant="ghost">Withdraw</flux:button>
                    </div>
                @endif
            </div>
        @endif

        @if ($this->city?->has_trade_post)
            <div class="space-y-2">
                <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-500">Survivors to challenge</p>
                @forelse ($this->survivorsHere as ['survivor' => $survivor, 'odds' => $odds])
                    <div wire:key="duellist-{{ $survivor->id }}" class="flex items-center justify-between gap-2 rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm text-zinc-200"><a href="{{ route('survivors.show', $survivor) }}" wire:navigate><x-survivor-name :user="$survivor" /></a></p>
                            <p class="font-mono text-[10px] text-zinc-500">Rating {{ $survivor->duel_rating }} · {{ $odds === App\FightOdds::Deadly ? 'Likely to lose' : $odds->label() }}</p>
                        </div>
                        <flux:button wire:click="challenge({{ $survivor->id }})" size="xs" variant="primary" :disabled="$this->outgoingRequest !== null" data-test="duel-challenge-{{ $survivor->id }}">Challenge</flux:button>
                    </div>
                @empty
                    <p class="rounded-lg border border-dashed border-zinc-800 px-3 py-6 text-center text-xs text-zinc-500">Nobody here is taking duels right now.</p>
                @endforelse
            </div>
        @else
            <p class="rounded-lg border border-dashed border-zinc-800 px-3 py-6 text-center text-xs text-zinc-500">Duels are only fought at trade posts. The Trade tab shows the nearest one.</p>
        @endif

        @if ($this->recentDuels->isNotEmpty())
            <div class="space-y-2">
                <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-500">Recent duels</p>
                @foreach ($this->recentDuels as $duel)
                    @php
                        $rival = $duel->otherSide($me);
                        $result = $duel->resultFor($me);
                        $ratingChange = $duel->ratingChangeFor($me);
                    @endphp
                    <details wire:key="duel-{{ $duel->id }}" class="rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2" data-test="duel-result-{{ $duel->id }}">
                        <summary class="flex cursor-pointer items-center justify-between gap-2 text-sm text-zinc-200">
                            <span class="min-w-0 truncate">You <span @class(['text-emerald-400' => $result === 'won', 'text-red-300' => $result === 'lost'])>{{ $result }}</span> against {{ $rival->name }}</span>
                            <span class="shrink-0 font-mono text-xs text-zinc-400">{{ $duel->is_rated ? sprintf('%+d', $ratingChange) : 'Unrated' }}</span>
                        </summary>
                        <p class="mt-2 font-mono text-[10px] text-zinc-500">{{ $duel->fought_at->diffForHumans() }} · health left: you {{ $duel->isChallenger($me) ? $duel->challenger_health : $duel->opponent_health }}, them {{ $duel->isChallenger($me) ? $duel->opponent_health : $duel->challenger_health }}</p>
                        <ol class="mt-1 max-h-40 space-y-0.5 overflow-y-auto font-mono text-[11px] text-zinc-400">
                            @foreach ($duel->rounds ?? [] as $blow)
                                <li>{{ $blow['by'] === $me->id ? 'You' : $rival->name }} {{ $blow['damage'] > 0 ? 'hit for '.$blow['damage'] : 'missed' }}</li>
                            @endforeach
                        </ol>
                    </details>
                @endforeach
            </div>
        @endif

        <p class="font-mono text-[10px] text-zinc-500">
            No items, scrip or health are at stake. The loser recovers for {{ config('duels.loser_recovery_minutes') }} minutes.
            <a href="{{ route('profile.edit') }}" class="text-emerald-400 hover:underline" wire:navigate>{{ $me->accepts_duels ? 'Stop duel requests' : 'You are not taking requests' }}</a>
        </p>
    @endif
</div>
