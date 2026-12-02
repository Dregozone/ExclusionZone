<?php

namespace App\Livewire;

use App\Actions\Game\TradeAtBazaar;
use App\Actions\Game\TradeOnMarket;
use App\ItemRarity;
use App\Models\InventoryItem;
use App\Models\Item;
use App\Models\MarketListing;
use App\Models\User;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The Market tab of the trade board: listings from every trade post, the survivor's own listings and
 * deliveries, a form to list a stack, and recent sale prices for an item.
 */
class MarketBoard extends Component
{
    public const LISTINGS_SHOWN = 30;

    public string $search = '';

    public string $rarity = '';

    public bool $sameContinentOnly = false;

    public ?int $sellItemId = null;

    public int $sellQuantity = 1;

    public int $sellPrice = 10;

    public ?int $historyItemId = null;

    #[Computed]
    public function restriction(): ?string
    {
        return app(TradeAtBazaar::class)->restriction($this->player());
    }

    #[Computed]
    public function continent(): ?string
    {
        return $this->player()->location()->with('city.country:id,continent')->first()?->city?->country?->continent;
    }

    /**
     * @return Collection<int, MarketListing>
     */
    #[Computed]
    public function listings(): Collection
    {
        return MarketListing::query()
            ->forSale()
            ->with('item', 'city:id,city', 'seller:id,name')
            ->where('seller_id', '!=', $this->player()->id)
            ->when(trim($this->search) !== '', fn ($query) => $query->whereHas('item', fn ($items) => $items->where('name', 'like', '%'.trim($this->search).'%')))
            ->when(ItemRarity::tryFrom($this->rarity), fn ($query, ItemRarity $rarity) => $query->whereHas('item', fn ($items) => $items->where('rarity', $rarity)))
            ->when($this->sameContinentOnly, fn ($query) => $query->where('continent', $this->continent))
            ->orderBy('price')
            ->limit(self::LISTINGS_SHOWN)
            ->get();
    }

    /**
     * @return Collection<int, MarketListing>
     */
    #[Computed]
    public function myListings(): Collection
    {
        return MarketListing::query()
            ->with('item', 'city:id,city')
            ->where('seller_id', $this->player()->id)
            ->where(fn ($query) => $query->where('status', MarketListing::ACTIVE)->orWhere(fn ($sold) => $sold->where('status', MarketListing::SOLD)->whereNull('proceeds_collected_at')))
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, MarketListing>
     */
    #[Computed]
    public function myDeliveries(): Collection
    {
        return MarketListing::query()->with('item')->where('buyer_id', $this->player()->id)->where('status', MarketListing::SOLD)->whereNull('delivered_at')->orderBy('deliver_at')->get();
    }

    /**
     * @return Collection<int, InventoryItem>
     */
    #[Computed]
    public function sellable(): Collection
    {
        return $this->player()->inventoryItems()->with('item')->get()
            ->filter(fn (InventoryItem $inventoryItem): bool => $inventoryItem->item !== null && ! $inventoryItem->item->is_quest_item && $inventoryItem->quantity > 0)
            ->sortBy(fn (InventoryItem $inventoryItem): string => $inventoryItem->item->name)
            ->values();
    }

    /**
     * @return array{item: Item, sales: Collection<int, array{unit_price: float, quantity: int, sold_at: CarbonInterface}>}|null
     */
    #[Computed]
    public function history(): ?array
    {
        $item = $this->historyItemId === null ? null : Item::query()->find($this->historyItemId);

        return $item === null ? null : ['item' => $item, 'sales' => app(TradeOnMarket::class)->recentSales($item)];
    }

    public function deliveryFeeFor(MarketListing $listing): int
    {
        return app(TradeOnMarket::class)->deliveryFee($listing, $this->continent);
    }

    public function listForSale(TradeOnMarket $tradeOnMarket): void
    {
        $this->validate([
            'sellItemId' => ['required', 'integer', 'exists:items,id'],
            'sellQuantity' => ['required', 'integer', 'min:1'],
            'sellPrice' => ['required', 'integer', 'min:1', 'max:'.(int) config('shop.market.max_price')],
        ]);

        $this->attempt(function () use ($tradeOnMarket): string {
            $listing = $tradeOnMarket->list($this->player(), Item::query()->findOrFail($this->sellItemId), $this->sellQuantity, $this->sellPrice);

            return "Listed {$listing->quantity}x {$listing->item->name} for {$listing->price} scrip (fee ".$tradeOnMarket->listingFee($listing->price).').';
        });

        $this->reset('sellItemId', 'sellQuantity', 'sellPrice');
    }

    public function buy(int $listingId, TradeOnMarket $tradeOnMarket): void
    {
        $this->attempt(fn (): string => $tradeOnMarket->buy($this->player(), MarketListing::query()->findOrFail($listingId)));
    }

    public function cancel(int $listingId, TradeOnMarket $tradeOnMarket): void
    {
        $this->attempt(function () use ($listingId, $tradeOnMarket): string {
            $tradeOnMarket->cancel($this->player(), MarketListing::query()->findOrFail($listingId));

            return 'Listing cancelled. The goods are back in your pack.';
        });
    }

    public function collect(TradeOnMarket $tradeOnMarket): void
    {
        $this->attempt(function () use ($tradeOnMarket): string {
            $collected = $tradeOnMarket->collect($this->player());

            return $collected['proceeds'] === 0 && $collected['deliveries'] === 0
                ? 'Nothing to collect yet.'
                : "Collected {$collected['proceeds']} scrip and {$collected['deliveries']} ".str('delivery')->plural($collected['deliveries']).'.';
        });
    }

    public function showHistory(int $itemId): void
    {
        $this->historyItemId = $this->historyItemId === $itemId ? null : $itemId;
    }

    /**
     * @param  callable(): string  $action
     */
    private function attempt(callable $action): void
    {
        try {
            Flux::toast(variant: 'success', text: $action());
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        }

        unset($this->listings, $this->myListings, $this->myDeliveries, $this->sellable, $this->history);
    }

    private function player(): User
    {
        /** @var User */
        return auth()->user();
    }
}
