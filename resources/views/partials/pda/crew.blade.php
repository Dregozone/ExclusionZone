{{-- PDA Crew tab, loaded when the survivor first opens it (see PdaTabController): their crew at a glance, or the invites waiting for an answer. --}}
<div class="space-y-4 p-4" data-test="pda-crew">
    <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Crew</p>

    @if ($crew)
        <div class="rounded-lg border border-violet-500/30 bg-violet-950/20 p-3" data-test="pda-crew-summary">
            <p class="text-sm font-semibold text-zinc-100"><span class="font-mono text-violet-300">[{{ $crew->tag }}]</span> {{ $crew->name }}</p>
            <p class="mt-1 font-mono text-[10px] uppercase tracking-wider text-zinc-500">
                {{ $crew->memberships_count }} / {{ config('crews.max_members') }} survivors{{ $crew->isLedBy($player) ? ' · you lead' : '' }}
            </p>
        </div>
        <p class="text-xs text-zinc-400">Talk on the crew channel from the Radio tab. The shared stash opens at any trade post.</p>
        <a href="{{ route('crew.mine') }}" wire:navigate class="inline-flex items-center gap-1 rounded border border-violet-500/40 px-3 py-1.5 font-mono text-[10px] uppercase tracking-wider text-violet-200 hover:bg-violet-900/30 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-violet-400" data-test="pda-crew-open">
            Open crew page
        </a>
    @else
        @forelse ($crewInvites as $invite)
            <div class="space-y-2 rounded-lg border border-zinc-800 bg-zinc-900/50 p-3" data-test="pda-crew-invite-{{ $invite->id }}">
                <p class="text-sm text-zinc-200">
                    <span class="font-mono text-violet-300">[{{ $invite->crew->tag }}]</span> {{ $invite->crew->name }}
                    <span class="block font-mono text-[10px] uppercase tracking-wider text-zinc-500">
                        {{ $invite->crew->memberships_count }} / {{ config('crews.max_members') }} survivors{{ $invite->inviter ? ' · invited by '.$invite->inviter->name : '' }}
                    </span>
                </p>
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('crew-invites.accept', $invite) }}" data-quick-action>
                        @csrf
                        <button type="submit" class="rounded-sm bg-ez-signal px-3 py-1.5 font-mono text-[10px] uppercase tracking-wider text-ez-signal-ink hover:bg-emerald-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400">Join</button>
                    </form>
                    <form method="POST" action="{{ route('crew-invites.decline', $invite) }}" data-quick-action>
                        @csrf
                        <button type="submit" class="rounded-sm border border-zinc-700 px-3 py-1.5 font-mono text-[10px] uppercase tracking-wider text-zinc-300 hover:border-zinc-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400">Decline</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-xs text-zinc-400">You are not in a crew. A crew leader can invite you, or you can found your own.</p>
        @endforelse
        <a href="{{ route('crew.mine') }}" wire:navigate class="inline-flex items-center gap-1 rounded border border-zinc-700 px-3 py-1.5 font-mono text-[10px] uppercase tracking-wider text-zinc-300 hover:border-violet-500/40 hover:text-violet-200 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-violet-400" data-test="pda-crew-found">
            Found a crew
        </a>
    @endif
</div>
