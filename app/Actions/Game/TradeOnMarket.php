<?php

namespace App\Actions\Game;

use App\Models\Item;
use App\Models\MarketListing;
use App\Models\User;
use App\ScripSource;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asynchronous market listings at trade posts. A survivor lists a stack for a scrip price (paying a
 * small listing fee, a scrip sink) and the goods go into escrow. Anyone at a trade post can buy it:
 * on the same continent the goods arrive at once; from another continent the buyer pays a delivery
 * fee and collects them after a delay. Sellers collect their proceeds at any trade post, and unsold
 * listings expire and go back to the seller. Rates are in config('shop.market').
 */
class TradeOnMarket
{
    public function __construct(public TradeAtBazaar $tradeAtBazaar, public RecordScripChange $recordScripChange) {}

    public function listingFee(int $price): int
    {
        return max(1, (int) ceil($price * (int) config('shop.market.listing_fee_percent') / 100));
    }

    /**
     * What a buyer standing on the given continent pays on top of the price.
     */
    public function deliveryFee(MarketListing $listing, ?string $buyerContinent): int
    {
        return $buyerContinent === $listing->continent ? 0 : max(1, (int) ceil($listing->price * (int) config('shop.market.delivery_fee_percent') / 100));
    }

    /**
     * @throws AuthorizationException
     */
    public function list(User $user, Item $item, int $quantity, int $price): MarketListing
    {
        $this->authorize($user);

        if ($item->is_quest_item) {
            throw new AuthorizationException("{$item->name} is a quest item and can't be sold.");
        }

        if ($quantity < 1 || $price < 1 || $price > (int) config('shop.market.max_price')) {
            throw new AuthorizationException('Choose how many to sell and a price between 1 and '.number_format((int) config('shop.market.max_price')).' scrip.');
        }

        return DB::transaction(function () use ($user, $item, $quantity, $price): MarketListing {
            $inventoryItem = $user->inventoryItems()->where('item_id', $item->id)->lockForUpdate()->first();

            if ($inventoryItem === null || $inventoryItem->quantity < $quantity) {
                throw new AuthorizationException("You are not carrying {$quantity} {$item->name}.");
            }

            $fee = $this->listingFee($price);
            $scripHeld = (int) User::query()->whereKey($user->id)->lockForUpdate()->value('scrip');

            if ($scripHeld < $fee) {
                throw new AuthorizationException("The listing fee is {$fee} scrip and you have {$scripHeld}.");
            }

            $inventoryItem->quantity <= $quantity ? $inventoryItem->delete() : $inventoryItem->decrement('quantity', $quantity);
            ($this->recordScripChange)($user, -$fee, ScripSource::MarketListingFee, $item, $quantity);

            $city = $user->location->city->loadMissing('country:id,continent');

            return MarketListing::query()->create([
                'seller_id' => $user->id,
                'item_id' => $item->id,
                'quantity' => $quantity,
                'price' => $price,
                'city_id' => $city->id,
                'continent' => (string) $city->country?->continent,
                'status' => MarketListing::ACTIVE,
                'expires_at' => now()->addDays((int) config('shop.market.expiry_days')),
            ]);
        });
    }

    /**
     * @return string what happened, for the survivor
     *
     * @throws AuthorizationException
     */
    public function buy(User $user, MarketListing $listing): string
    {
        $this->authorize($user);
        $buyerContinent = $user->location->city->loadMissing('country:id,continent')->country?->continent;

        return DB::transaction(function () use ($user, $listing, $buyerContinent): string {
            $listing = MarketListing::query()->with('item')->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if ($listing->seller_id === $user->id) {
                throw new AuthorizationException('That is your own listing. Cancel it to take the goods back.');
            }

            if ($listing->status !== MarketListing::ACTIVE || $listing->expires_at->lte(now())) {
                throw new AuthorizationException('Someone got there first: that listing is no longer for sale.');
            }

            $deliveryFee = $this->deliveryFee($listing, $buyerContinent);
            $cost = $listing->price + $deliveryFee;
            $scripHeld = (int) User::query()->whereKey($user->id)->lockForUpdate()->value('scrip');

            if ($scripHeld < $cost) {
                throw new AuthorizationException("That costs {$cost} scrip and you have {$scripHeld}.");
            }

            // Claim the listing with a conditional update, so two buyers can never both get it.
            $claimed = MarketListing::query()->whereKey($listing->id)->where('status', MarketListing::ACTIVE)->update([
                'status' => MarketListing::SOLD,
                'buyer_id' => $user->id,
                'sold_at' => now(),
                'delivery_fee' => $deliveryFee,
                'deliver_at' => $deliveryFee > 0 ? now()->addMinutes((int) config('shop.market.delivery_minutes')) : now(),
                'delivered_at' => $deliveryFee > 0 ? null : now(),
            ]);

            if ($claimed !== 1) {
                throw new AuthorizationException('Someone got there first: that listing is no longer for sale.');
            }

            ($this->recordScripChange)($user, -$listing->price, ScripSource::MarketPurchase, $listing->item, $listing->quantity);
            ($this->recordScripChange)($user, -$deliveryFee, ScripSource::MarketDeliveryFee, $listing->item, $listing->quantity);

            if ($deliveryFee > 0) {
                return "You bought {$listing->quantity}x {$listing->item->name} for {$listing->price} scrip plus {$deliveryFee} delivery. Collect it at any trade post in ".config('shop.market.delivery_minutes').' minutes.';
            }

            $this->give($user, $listing->item_id, $listing->quantity);

            return "You bought {$listing->quantity}x {$listing->item->name} for {$listing->price} scrip.";
        });
    }

    /**
     * Take an unsold listing off the market and put the goods back in the pack. The fee is not refunded.
     *
     * @throws AuthorizationException
     */
    public function cancel(User $user, MarketListing $listing): void
    {
        DB::transaction(function () use ($user, $listing): void {
            $cancelled = MarketListing::query()->whereKey($listing->id)->where('seller_id', $user->id)->where('status', MarketListing::ACTIVE)->update(['status' => MarketListing::CANCELLED]);

            if ($cancelled !== 1) {
                throw new AuthorizationException('That listing is no longer yours to cancel.');
            }

            $this->give($user, $listing->item_id, $listing->quantity);
        });
    }

    /**
     * Collect proceeds from sold listings and goods delivered from other continents, at a trade post.
     *
     * @return array{proceeds: int, deliveries: int}
     *
     * @throws AuthorizationException
     */
    public function collect(User $user): array
    {
        $this->authorize($user);

        return DB::transaction(function () use ($user): array {
            $proceeds = 0;
            $deliveries = 0;

            foreach (MarketListing::query()->with('item')->where('seller_id', $user->id)->where('status', MarketListing::SOLD)->whereNull('proceeds_collected_at')->lockForUpdate()->get() as $sold) {
                $sold->update(['proceeds_collected_at' => now()]);
                ($this->recordScripChange)($user, $sold->price, ScripSource::MarketProceeds, $sold->item, $sold->quantity);
                $proceeds += $sold->price;
            }

            foreach (MarketListing::query()->where('buyer_id', $user->id)->where('status', MarketListing::SOLD)->whereNull('delivered_at')->where('deliver_at', '<=', now())->lockForUpdate()->get() as $delivery) {
                $delivery->update(['delivered_at' => now()]);
                $this->give($user, $delivery->item_id, $delivery->quantity);
                $deliveries++;
            }

            return ['proceeds' => $proceeds, 'deliveries' => $deliveries];
        });
    }

    /**
     * Send listings past their expiry back to their sellers' packs.
     */
    public function expireListings(): int
    {
        $expired = 0;

        MarketListing::query()->where('status', MarketListing::ACTIVE)->where('expires_at', '<=', now())->each(function (MarketListing $listing) use (&$expired): void {
            DB::transaction(function () use ($listing, &$expired): void {
                if (MarketListing::query()->whereKey($listing->id)->where('status', MarketListing::ACTIVE)->update(['status' => MarketListing::EXPIRED]) === 1) {
                    $this->give($listing->seller, $listing->item_id, $listing->quantity);
                    $expired++;
                }
            });
        });

        return $expired;
    }

    /**
     * The last sale prices of an item, newest first, per unit.
     *
     * @return Collection<int, array{unit_price: float, quantity: int, sold_at: CarbonInterface}>
     */
    public function recentSales(Item $item): Collection
    {
        return MarketListing::query()
            ->where('item_id', $item->id)
            ->where('status', MarketListing::SOLD)
            ->latest('sold_at')
            ->limit((int) config('shop.market.recent_sales_shown'))
            ->get()
            ->map(fn (MarketListing $listing): array => ['unit_price' => round($listing->unitPrice(), 1), 'quantity' => $listing->quantity, 'sold_at' => $listing->sold_at]);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(User $user): void
    {
        $restriction = $this->tradeAtBazaar->restriction($user);

        if ($restriction !== null) {
            throw new AuthorizationException($restriction === 'There is no bazaar here. Find a trade post.' ? 'The market is only open at trade posts.' : $restriction);
        }
    }

    private function give(User $user, int $itemId, int $quantity): void
    {
        $user->inventoryItems()->firstOrCreate(['item_id' => $itemId], ['quantity' => 0])->increment('quantity', $quantity);
    }
}
