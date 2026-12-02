{{-- PDA Gear tab, loaded when the survivor first opens it (see PdaTabController). --}}
<div class="space-y-4 p-4">
    <div>
        <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Worn gear</p>
        <p class="mt-1 text-xs text-zinc-500">Wear one item per slot. Tools speed up their skill's work, and held weapons hit harder in fights. Worn items leave your pack until you take them off.</p>
    </div>

    @php $slots = collect($gear['slots'])->keyBy(fn (array $entry): string => $entry['slot']->value); @endphp
    <div class="grid grid-cols-3 gap-2" data-test="gear-slots">
        @foreach ([null, 'head', null, 'right_arm', 'body', 'left_arm', null, 'feet', null] as $slotKey)
            @if ($slotKey === null)
                <div aria-hidden="true"></div>
            @else
                @php $entry = $slots[$slotKey]; @endphp
                @if ($entry['item'])
                    <form method="POST" action="{{ route('gear.unequip') }}" data-quick-action>
                        @csrf
                        <input type="hidden" name="slot" value="{{ $slotKey }}">
                        <button type="submit" class="group flex w-full flex-col items-center gap-1 rounded-lg border border-emerald-700/50 bg-emerald-950/30 p-1.5 text-center transition hover:border-red-400/60" title="Take off {{ $entry['item']->name }}" data-test="gear-slot-{{ $slotKey }}">
                            <x-zone.item-image :item="$entry['item']" class="aspect-square w-full" />
                            <span class="w-full truncate text-[10px] text-zinc-200">{{ $entry['item']->name }}</span>
                            <span class="font-mono text-[9px] tracking-wider text-zinc-500 uppercase group-hover:text-red-300">{{ $entry['slot']->label() }} · take off</span>
                        </button>
                    </form>
                @else
                    <div class="flex aspect-[3/4] flex-col items-center justify-center rounded-lg border border-dashed border-zinc-700 p-1.5 text-center" data-test="gear-slot-{{ $slotKey }}">
                        <span class="font-mono text-[9px] tracking-wider text-zinc-600 uppercase">{{ $entry['slot']->label() }}</span>
                        <span class="mt-1 text-[10px] text-zinc-700">Empty</span>
                    </div>
                @endif
            @endif
        @endforeach
    </div>

    <div class="rounded-lg border border-zinc-800 bg-zinc-900/50 p-3">
        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">What your gear does</p>
        @if ($gear['effects'] === [])
            <p class="mt-1 text-xs text-zinc-500">Nothing yet. Put on boots, tools or a mask to work faster and stay safer.</p>
        @else
            <ul class="mt-1 space-y-0.5 text-xs text-emerald-300" data-test="gear-effects">
                @foreach ($gear['effects'] as $effect)
                    <li>{{ $effect }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="space-y-2">
        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">Wearable gear in your pack</p>
        @forelse ($gear['wearables'] as $wearable)
            <div class="flex items-center gap-3 rounded-lg border border-zinc-800 bg-zinc-900/50 p-2">
                <x-zone.item-image :item="$wearable['item']" :quantity="$wearable['owned']" class="size-12" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-zinc-200">{{ $wearable['item']->name }}</p>
                    <p class="text-[11px] text-zinc-500">{{ implode(' · ', $wearable['item']->equipEffects()) ?: 'No bonus' }}</p>
                </div>
                <div class="flex shrink-0 flex-col gap-1">
                    @foreach ($wearable['slots'] as $slot)
                        <form method="POST" action="{{ route('gear.equip') }}" data-quick-action>
                            @csrf
                            <input type="hidden" name="item_id" value="{{ $wearable['item']->id }}">
                            <input type="hidden" name="slot" value="{{ $slot->value }}">
                            <flux:button type="submit" size="xs" variant="primary" data-test="equip-{{ $wearable['item']->key }}-{{ $slot->value }}">
                                {{ count($wearable['slots']) > 1 ? $slot->label() : 'Wear' }}
                            </flux:button>
                        </form>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="rounded-lg border border-dashed border-zinc-800 px-3 py-4 text-center text-xs text-zinc-600">No wearable gear in your pack. Bazaars at trade posts sell boots, tools and masks.</p>
        @endforelse
    </div>
</div>
