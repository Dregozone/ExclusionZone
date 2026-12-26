{{-- PDA Premium cosmetics tab, loaded when the survivor first opens it (see PdaTabController). --}}
@php
    $isSupporter = $player->hasPremiumEntitlement();
    $worn = $player->cosmeticLoadout?->only(App\Models\PremiumCosmetic::LOADOUT_COLUMNS) ?? [];
@endphp
<div class="space-y-4 p-4">
    <div class="flex items-center justify-between">
        <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-500">Cosmetics</p>
        <span class="rounded border px-2 py-0.5 font-mono text-[10px] {{ $isSupporter ? 'border-emerald-800/50 bg-emerald-900/40 text-emerald-400' : 'border-zinc-800 bg-zinc-900 text-zinc-500' }}">
            {{ $isSupporter ? 'SUPPORTER' : 'NOT A SUPPORTER' }}
        </span>
    </div>
    <p class="text-xs text-zinc-500">
        Pure style upgrades. No stat boosts, no yield bonuses, no combat modifiers.
        <a href="{{ route($isSupporter ? 'supporter.edit' : 'supporters') }}" class="text-emerald-400 hover:underline">{{ $isSupporter ? 'Your membership' : 'Support the Zone' }}</a>
        &middot; <a href="{{ route('recruit.edit') }}" class="text-emerald-400 hover:underline">Recruit a friend</a>
    </p>

    @if ($isSupporter || $cosmeticPresets->isNotEmpty())
        <div class="space-y-2" data-test="cosmetic-presets">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-500">Saved looks</p>
            <div class="grid grid-cols-3 gap-2">
                @foreach (range(1, config('supporters.preset_slots')) as $slot)
                    <div class="space-y-1.5 rounded-lg border border-zinc-800 bg-zinc-900/50 p-2 text-center">
                        <p class="font-mono text-xs text-zinc-200">Look {{ $slot }}</p>
                        @if ($cosmeticPresets->contains('slot', $slot))
                            <form method="POST" action="{{ route('cosmetic-presets.wear', $slot) }}">
                                @csrf
                                <flux:button type="submit" size="xs" variant="primary" class="w-full">Wear</flux:button>
                            </form>
                        @endif
                        @if ($isSupporter)
                            <form method="POST" action="{{ route('cosmetic-presets.save', $slot) }}">
                                @csrf
                                <flux:button type="submit" size="xs" variant="ghost" class="w-full">Save</flux:button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @foreach ($cosmetics as $type => $options)
        @php($column = App\Models\PremiumCosmetic::LOADOUT_COLUMNS[$type] ?? null)
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-500">{{ $type === 'ui_theme' ? 'UI Theme' : ($type === 'pda_skin' ? 'PDA Skin' : Str::headline($type)) }}</p>
            @foreach ($options as $cosmetic)
                @php($isOwned = $ownedCosmeticIds->contains($cosmetic->id))
                @php($isWorn = $column !== null && ($worn[$column] ?? null) === $cosmetic->id)
                <div class="flex items-center justify-between rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2.5" data-test="cosmetic-{{ $cosmetic->styleKey() }}">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-zinc-200">{{ $cosmetic->name }}</p>
                        <p class="mt-0.5 text-xs text-zinc-500">{{ $isOwned ? $cosmetic->description : $cosmetic->unlockLabel() }}</p>
                    </div>
                    @if ($isOwned && $column === null)
                        <span class="ml-2 shrink-0 font-mono text-[10px] uppercase text-emerald-400">Use on radio</span>
                    @elseif ($isWorn)
                        <form method="POST" action="{{ route('cosmetics.destroy', $type) }}" class="ml-2 shrink-0">
                            @csrf
                            @method('DELETE')
                            <flux:button type="submit" size="sm" variant="ghost" aria-label="Take off {{ $cosmetic->name }}">Take off</flux:button>
                        </form>
                    @elseif ($isOwned)
                        <form method="POST" action="{{ route('cosmetics.store') }}" class="ml-2 shrink-0">
                            @csrf
                            <input type="hidden" name="premium_cosmetic_id" value="{{ $cosmetic->id }}">
                            <flux:button type="submit" size="sm" variant="ghost" aria-label="Equip {{ $cosmetic->name }}">Equip</flux:button>
                        </form>
                    @else
                        <span class="ml-2 shrink-0 font-mono text-[10px] uppercase text-zinc-500">Locked</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endforeach
</div>
