{{-- PDA Bazaar tab, loaded when the survivor first opens it (see PdaTabController). --}}
@php
    $shop = [
        'sellRatio' => (int) config('shop.sell_ratio_percent'),
        'barterBonus' => $bazaar['barter_sell_bonus_percent'],
        'bulkTenths' => (int) config('shop.bulk_bonus_tenths_percent_per_item'),
        'maxBulk' => (int) config('shop.maximum_bulk_bonus_percent'),
    ];
@endphp

<div class="space-y-4 p-4">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Bazaar</p>
            <p class="mt-1 text-xs text-zinc-500">Sell goods for scrip and buy supplies. Each trade post keeps its own stock, and other survivors usually pay more than the bazaar does.</p>
        </div>
        <x-zone.scrip :amount="$bazaar['scrip']" class="shrink-0 rounded-sm border border-amber-400/40 px-2 py-1 text-sm text-amber-200" data-test="bazaar-scrip" />
    </div>

    @if ($bazaar['restriction'])
        <p class="rounded-lg border border-amber-800/40 bg-amber-900/20 px-3 py-2 text-xs text-amber-400/90" data-test="bazaar-restriction">{{ $bazaar['restriction'] }}</p>
    @else
        <p class="text-[11px] text-zinc-500" data-test="bazaar-barter">
            Your Barter skill: sales pay +{{ $bazaar['barter_sell_bonus_percent'] }}%, purchases cost -{{ $bazaar['barter_buy_discount_percent'] }}%. Selling a stack at once pays a little extra.
        </p>

        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">Buy</p>
            @foreach ($bazaar['stock'] as $offer)
                <form
                    method="POST"
                    action="{{ route('bazaar.buy') }}"
                    x-data="{ quantity: 1, price: {{ $offer['price'] }}, scrip: {{ $bazaar['scrip'] }} }"
                    class="flex items-center gap-2.5 rounded-lg border border-zinc-800 bg-zinc-900/50 p-2"
                    data-quick-action
                >
                    @csrf
                    <input type="hidden" name="item_id" value="{{ $offer['item']->id }}">
                    <x-zone.item-image :item="$offer['item']" class="size-11" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-zinc-200">{{ $offer['item']->name }}</p>
                        <p class="truncate text-[11px] text-zinc-500">{{ implode(' · ', $offer['item']->equipEffects()) ?: collect(['Hunger -'.$offer['item']->hunger_restored => $offer['item']->hunger_restored, 'Health +'.$offer['item']->health_restored => $offer['item']->health_restored])->filter()->keys()->implode(' · ') }}</p>
                        <x-zone.scrip :amount="$offer['price']" class="text-[11px] text-amber-200" />
                    </div>
                    <input type="number" name="quantity" min="1" max="99" x-model.number="quantity" class="w-12 shrink-0 rounded-sm border border-zinc-700 bg-zinc-950 px-1.5 py-1 text-right font-mono text-xs text-zinc-200" aria-label="How many {{ $offer['item']->name }} to buy">
                    <flux:button type="submit" size="xs" variant="primary" x-bind:disabled="quantity < 1 || quantity * price > scrip" data-test="buy-{{ $offer['item']->key }}">Buy</flux:button>
                </form>
            @endforeach
        </div>

        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">Sell</p>
            @forelse ($bazaar['sellable'] as $goods)
                <form
                    method="POST"
                    action="{{ route('bazaar.sell') }}"
                    x-data="{
                        quantity: 1,
                        get total() {
                            const shop = @js($shop);
                            const bulk = Math.min(shop.maxBulk, Math.max(0, this.quantity - 1) * shop.bulkTenths / 10);

                            return Math.floor({{ $goods['item']->base_price }} * this.quantity * shop.sellRatio / 100 * (100 + shop.barterBonus + bulk) / 100);
                        },
                    }"
                    class="flex items-center gap-2.5 rounded-lg border border-zinc-800 bg-zinc-900/50 p-2"
                    data-quick-action
                >
                    @csrf
                    <input type="hidden" name="item_id" value="{{ $goods['item']->id }}">
                    <x-zone.item-image :item="$goods['item']" :quantity="$goods['owned']" class="size-11" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-zinc-200">{{ $goods['item']->name }}</p>
                        <p class="text-[11px] text-zinc-500">{{ $goods['unit_price'] }} each · you get <span class="font-mono text-amber-200" x-text="total">{{ $goods['unit_price'] }}</span> scrip</p>
                    </div>
                    <input type="number" name="quantity" min="1" max="{{ $goods['owned'] }}" x-model.number="quantity" class="w-12 shrink-0 rounded-sm border border-zinc-700 bg-zinc-950 px-1.5 py-1 text-right font-mono text-xs text-zinc-200" aria-label="How many {{ $goods['item']->name }} to sell">
                    <flux:button type="submit" size="xs" x-bind:disabled="quantity < 1 || quantity > {{ $goods['owned'] }}" data-test="sell-{{ $goods['item']->key }}">Sell</flux:button>
                </form>
            @empty
                <p class="rounded-lg border border-dashed border-zinc-800 px-3 py-4 text-center text-xs text-zinc-600">Nothing in your pack the bazaar will buy. Quest items are never for sale.</p>
            @endforelse
        </div>
    @endif
</div>
