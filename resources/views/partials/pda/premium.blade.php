{{-- PDA Premium cosmetics tab, loaded when the survivor first opens it (see PdaTabController). --}}
<div class="space-y-4 p-4">
    <div class="flex items-center justify-between">
        <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Cosmetics</p>
        <span class="rounded border px-2 py-0.5 font-mono text-[10px] {{ $player->hasPremiumEntitlement() ? 'border-emerald-800/50 bg-emerald-900/40 text-emerald-400' : 'border-zinc-800 bg-zinc-900 text-zinc-600' }}">
            {{ $player->hasPremiumEntitlement() ? 'PREMIUM' : 'LOCKED' }}
        </span>
    </div>
    <p class="text-xs text-zinc-600">Pure style upgrades. No stat boosts, no yield bonuses, no combat modifiers.</p>

    @foreach ($cosmetics as $type => $options)
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">{{ Str::headline($type) }}</p>
            @foreach ($options as $cosmetic)
                <form method="POST" action="{{ route('cosmetics.store') }}" class="flex items-center justify-between rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2.5 transition-colors hover:border-zinc-700">
                    @csrf
                    <input type="hidden" name="premium_cosmetic_id" value="{{ $cosmetic->id }}">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-zinc-200">{{ $cosmetic->name }}</p>
                        <p class="mt-0.5 text-xs text-zinc-600">{{ $cosmetic->gameplay_bonus }}</p>
                    </div>
                    <flux:button type="submit" size="sm" variant="ghost" :disabled="! $player->hasPremiumEntitlement()" class="ml-2 shrink-0">
                        Equip
                    </flux:button>
                </form>
            @endforeach
        </div>
    @endforeach
</div>
