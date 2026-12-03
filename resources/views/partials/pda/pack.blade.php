{{-- PDA Pack (inventory) tab, loaded when the survivor first opens it (see PdaTabController). --}}
@php
    $rarityText = [
        'common' => 'text-ez-muted',
        'uncommon' => 'text-emerald-300',
        'rare' => 'text-sky-300',
        'epic' => 'text-fuchsia-300',
        'scorched' => 'text-orange-300',
    ];
@endphp

<div x-data="{ selected: null }" class="p-4">
    <p class="mb-3 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Inventory</p>
    <div>
        @if ($inventory->isEmpty())
            <div class="flex flex-col items-center justify-center py-12 text-center">
                <svg class="mb-3 h-8 w-8 text-zinc-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                </svg>
                <p class="text-xs text-zinc-600">Pack is empty.</p>
                <p class="mt-1 text-xs text-zinc-700">Complete a city action to collect loot.</p>
            </div>
        @else
            <ul class="grid grid-cols-4 gap-2" role="list" data-test="pack-grid">
                @foreach ($inventory as $inventoryItem)
                    <li class="group relative">
                        <button
                            type="button"
                            @click="selected = selected === {{ $inventoryItem->item->id }} ? null : {{ $inventoryItem->item->id }}"
                            :aria-pressed="(selected === {{ $inventoryItem->item->id }}).toString()"
                            :class="selected === {{ $inventoryItem->item->id }} ? 'ring-2 ring-emerald-400' : ''"
                            class="block w-full rounded-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                            title="{{ $inventoryItem->item->name }}"
                            data-test="pack-item-{{ $inventoryItem->item->key }}"
                        >
                            <x-zone.item-image :item="$inventoryItem->item" :quantity="$inventoryItem->quantity" class="aspect-square w-full" />
                            <span class="sr-only">{{ $inventoryItem->item->name }}, {{ $inventoryItem->quantity }} carried</span>
                        </button>
                        <span class="pointer-events-none absolute -top-7 left-1/2 z-10 hidden -translate-x-1/2 rounded-sm bg-black/90 px-1.5 py-0.5 font-mono text-[10px] whitespace-nowrap text-ez-ink pointer-fine:group-hover:block" aria-hidden="true">{{ $inventoryItem->item->name }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-center text-[11px] text-zinc-600" x-show="selected === null">Tap an item to read about it.</p>

            @foreach ($inventory as $inventoryItem)
                @php
                    $item = $inventoryItem->item;
                    $facts = array_values(array_filter([
                        $item->hunger_restored ? 'Hunger -'.$item->hunger_restored : null,
                        $item->fatigue_restored ? 'Fatigue -'.$item->fatigue_restored : null,
                        $item->health_restored ? 'Health +'.$item->health_restored : null,
                        ...$item->equipEffects(),
                        $item->isWeapon() && ! $item->isWearable() ? 'Attack +'.$item->attack_bonus : null,
                        $item->isSellable() ? 'Worth '.$item->base_price.' scrip' : null,
                    ]));
                @endphp
                <div x-show="selected === {{ $item->id }}" x-cloak class="mt-3 rounded-lg border border-zinc-800 bg-zinc-900/60 p-3" data-test="pack-detail-{{ $item->key }}">
                    <div class="flex items-start gap-3">
                        <x-zone.item-image :item="$item" class="size-16" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-zinc-100">{{ $item->name }} <span class="font-mono text-zinc-500">×{{ $inventoryItem->quantity }}</span></p>
                            <p class="font-mono text-[10px] tracking-wider uppercase {{ $rarityText[$item->rarity->value] }}">{{ $item->rarity->label() }}@if ($item->is_quest_item) · Quest item @endif</p>
                            <p class="mt-1 text-xs text-zinc-400">{{ $item->description }}</p>
                        </div>
                    </div>
                    @if ($facts !== [])
                        <ul class="mt-2 flex flex-wrap gap-1 text-[11px]">
                            @foreach ($facts as $fact)
                                <li class="rounded-sm border border-zinc-700 px-1.5 py-0.5 text-zinc-300">{{ $fact }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($item->isFood())
                            <form method="POST" action="{{ route('food.eat') }}" data-quick-action>
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $item->id }}">
                                <flux:button type="submit" size="sm">Eat one</flux:button>
                            </form>
                        @elseif ($item->isMedical())
                            <form method="POST" action="{{ route('medical.use') }}" data-quick-action>
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $item->id }}">
                                <flux:button type="submit" size="sm">Use one</flux:button>
                            </form>
                        @endif
                        @if ($item->isWearable())
                            <form method="POST" action="{{ route('gear.equip') }}" data-quick-action>
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $item->id }}">
                                <flux:button type="submit" size="sm" variant="primary">Wear it</flux:button>
                            </form>
                        @endif
                        <flux:button type="button" size="sm" variant="ghost" @click="selected = null">Close</flux:button>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>
