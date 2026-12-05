<div class="space-y-4" data-test="market-board">
    <p class="text-xs text-zinc-500">
        List a stack at any trade post and other survivors can buy it while you're away. Listing costs {{ config('shop.market.listing_fee_percent') }}% of the price.
        Buyers on another continent pay {{ config('shop.market.delivery_fee_percent') }}% delivery and collect after {{ config('shop.market.delivery_minutes') }} minutes. Unsold listings come back after {{ config('shop.market.expiry_days') }} days.
    </p>

    @if ($this->restriction)
        <p class="rounded-lg border border-amber-800/40 bg-amber-900/20 px-3 py-2 text-xs text-amber-400/90" data-test="market-restriction">{{ $this->restriction === 'There is no bazaar here. Find a trade post.' ? 'The market is only open at trade posts. You can still browse.' : $this->restriction }}</p>
    @endif

    @if ($this->myDeliveries->isNotEmpty() || $this->myListings->where('status', \App\Models\MarketListing::SOLD)->isNotEmpty())
        <div class="flex items-center justify-between gap-3 rounded-lg border border-emerald-700/50 bg-emerald-950/30 p-3">
            <p class="text-xs text-emerald-200">
                {{ $this->myListings->where('status', \App\Models\MarketListing::SOLD)->sum('price') }} scrip waiting from sales
                @if ($this->myDeliveries->isNotEmpty()) · {{ $this->myDeliveries->count() }} {{ Str::plural('delivery', $this->myDeliveries->count()) }} on the way @endif
            </p>
            <flux:button size="xs" variant="primary" wire:click="collect" :disabled="$this->restriction !== null" data-test="market-collect">Collect</flux:button>
        </div>
    @endif

    <div class="space-y-2">
        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">For sale</p>
        <div class="grid grid-cols-2 gap-2">
            <flux:input size="sm" wire:model.live.debounce.300ms="search" placeholder="Search items…" aria-label="Search listings" />
            <flux:select size="sm" wire:model.live="rarity" aria-label="Filter by rarity">
                <flux:select.option value="">Any rarity</flux:select.option>
                @foreach (\App\ItemRarity::cases() as $rarityOption)
                    <flux:select.option value="{{ $rarityOption->value }}">{{ $rarityOption->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <label class="flex items-center gap-2 text-xs text-zinc-400"><flux:checkbox wire:model.live="sameContinentOnly" /> Only my continent (no delivery fee)</label>

        @forelse ($this->listings as $listing)
            @php($deliveryFee = $this->deliveryFeeFor($listing))
            <div class="rounded-lg border border-zinc-800 bg-zinc-900/50 p-2" wire:key="listing-{{ $listing->id }}" data-test="market-listing-{{ $listing->id }}">
                <div class="flex items-center gap-2.5">
                    <x-zone.item-image :item="$listing->item" :quantity="$listing->quantity" class="size-11" />
                    <div class="min-w-0 flex-1">
                        <button type="button" wire:click="showHistory({{ $listing->item_id }})" class="truncate text-left text-sm font-medium text-zinc-200 hover:underline">{{ $listing->item->name }}</button>
                        <p class="truncate text-[11px] text-zinc-500">{{ $listing->city?->city }} · {{ $listing->seller?->name }}@if ($deliveryFee > 0) · +{{ $deliveryFee }} delivery @endif</p>
                        <x-zone.scrip :amount="$listing->price" class="text-[11px] text-amber-200" />
                    </div>
                    <flux:button size="xs" variant="primary" wire:click="buy({{ $listing->id }})" wire:confirm="Buy {{ $listing->quantity }}x {{ $listing->item->name }} for {{ $listing->price + $deliveryFee }} scrip?" :disabled="$this->restriction !== null" data-test="market-buy-{{ $listing->id }}">Buy</flux:button>
                </div>
                @if ($this->history && $this->history['item']->id === $listing->item_id)
                    <div class="mt-2 border-t border-zinc-800 pt-2 text-[11px] text-zinc-400" data-test="market-history">
                        <p class="font-mono text-[10px] uppercase tracking-wider text-zinc-600">Last {{ config('shop.market.recent_sales_shown') }} sales (per unit)</p>
                        @if ($this->history['sales']->isEmpty())
                            <p class="mt-1">No sales yet.</p>
                        @else
                            <p class="mt-1 font-mono">{{ $this->history['sales']->pluck('unit_price')->implode(' · ') }}</p>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="rounded-lg border border-dashed border-zinc-800 px-3 py-4 text-center text-xs text-zinc-600">No listings match.</p>
        @endforelse
    </div>

    <form wire:submit="listForSale" class="space-y-2 rounded-lg border border-zinc-800 bg-zinc-900/50 p-3" data-test="market-list-form">
        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">List from your pack</p>
        <flux:select size="sm" wire:model="sellItemId" aria-label="Item to list">
            <flux:select.option value="">Choose an item…</flux:select.option>
            @foreach ($this->sellable as $inventoryItem)
                <flux:select.option value="{{ $inventoryItem->item_id }}">{{ $inventoryItem->item->name }} ({{ $inventoryItem->quantity }})</flux:select.option>
            @endforeach
        </flux:select>
        <div class="grid grid-cols-2 gap-2">
            <flux:input size="sm" type="number" min="1" wire:model="sellQuantity" label="How many" />
            <flux:input size="sm" type="number" min="1" wire:model="sellPrice" label="Total price" />
        </div>
        <flux:button type="submit" size="sm" variant="primary" class="w-full" :disabled="$this->restriction !== null">List for sale</flux:button>
    </form>

    @if ($this->myListings->isNotEmpty())
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">Your listings</p>
            @foreach ($this->myListings as $listing)
                <div class="flex items-center gap-2.5 rounded-lg border border-zinc-800 bg-zinc-900/50 p-2" wire:key="my-listing-{{ $listing->id }}" data-test="my-listing-{{ $listing->id }}">
                    <x-zone.item-image :item="$listing->item" :quantity="$listing->quantity" class="size-9" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm text-zinc-200">{{ $listing->item->name }} · {{ $listing->price }} scrip</p>
                        <p class="text-[11px] text-zinc-500">{{ $listing->status === \App\Models\MarketListing::SOLD ? 'Sold. Collect your scrip at any trade post.' : 'At '.$listing->city?->city.' · expires '.$listing->expires_at->diffForHumans() }}</p>
                    </div>
                    @if ($listing->status === \App\Models\MarketListing::ACTIVE)
                        <flux:button size="xs" variant="ghost" wire:click="cancel({{ $listing->id }})" wire:confirm="Cancel this listing? The fee isn't refunded.">Cancel</flux:button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
