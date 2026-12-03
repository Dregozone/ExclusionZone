<?php

use App\Actions\Game\TradeOnMarket;
use App\Livewire\MarketBoard;
use App\Livewire\TradeBoard;
use App\Models\City;
use App\Models\InventoryItem;
use App\Models\Item;
use App\Models\MarketListing;
use App\Models\ScripTransaction;
use App\Models\User;
use App\ScripSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function traderAt(string $cityName, int $scrip = 500): User
{
    $city = City::query()->where('city', $cityName)->firstOrFail();
    $user = User::factory()->create(['scrip' => $scrip]);
    $user->location()->update(['city_id' => $city->id, 'country_id' => $city->country_id]);

    return $user->fresh();
}

function carried(User $user, string $itemKey): int
{
    return (int) InventoryItem::query()->where('user_id', $user->id)->whereRelation('item', 'key', $itemKey)->value('quantity');
}

function stockTrader(User $user, string $itemKey, int $quantity): Item
{
    $item = Item::query()->where('key', $itemKey)->firstOrFail();
    $user->inventoryItems()->create(['item_id' => $item->id, 'quantity' => $quantity]);

    return $item;
}

test('listing a stack puts the goods in escrow and charges the listing fee', function () {
    $seller = traderAt('Warsaw', 100);
    $scrap = stockTrader($seller, 'scrap_metal', 10);

    $listing = app(TradeOnMarket::class)->list($seller, $scrap, 6, 200);

    expect(carried($seller, 'scrap_metal'))->toBe(4)
        ->and($listing->status)->toBe(MarketListing::ACTIVE)
        ->and($listing->continent)->toBe('Europe')
        ->and($seller->fresh()->scrip)->toBe(100 - 10)
        ->and(ScripTransaction::query()->where('source', ScripSource::MarketListingFee)->value('amount'))->toBe(-10);
});

test('buying on the same continent moves the goods at once and the seller collects the scrip', function () {
    $seller = traderAt('Warsaw', 100);
    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 5), 5, 120);
    $buyer = traderAt('Warsaw', 300);

    app(TradeOnMarket::class)->buy($buyer, $listing);

    expect(carried($buyer, 'scrap_metal'))->toBe(5)
        ->and($buyer->fresh()->scrip)->toBe(180)
        ->and($listing->fresh()->status)->toBe(MarketListing::SOLD);

    $sellerScrip = $seller->fresh()->scrip;
    expect(app(TradeOnMarket::class)->collect($seller->fresh()))->toBe(['proceeds' => 120, 'deliveries' => 0])
        ->and($seller->fresh()->scrip)->toBe($sellerScrip + 120)
        ->and(app(TradeOnMarket::class)->collect($seller->fresh()))->toBe(['proceeds' => 0, 'deliveries' => 0]);

    foreach ([$seller, $buyer] as $trader) {
        expect((int) ScripTransaction::query()->where('user_id', $trader->id)->sum('amount'))->toBe($trader->fresh()->scrip);
    }
});

test('buyers on another continent pay delivery and collect the goods after the delay', function () {
    $seller = traderAt('Warsaw', 100);
    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 3), 3, 100);
    $buyer = traderAt('Seattle', 300);

    app(TradeOnMarket::class)->buy($buyer, $listing);

    expect($buyer->fresh()->scrip)->toBe(300 - 100 - 10)
        ->and(carried($buyer, 'scrap_metal'))->toBe(0)
        ->and(app(TradeOnMarket::class)->collect($buyer->fresh())['deliveries'])->toBe(0);

    Carbon::setTestNow(now()->addMinutes((int) config('shop.market.delivery_minutes') + 1));
    expect(app(TradeOnMarket::class)->collect($buyer->fresh())['deliveries'])->toBe(1)
        ->and(carried($buyer, 'scrap_metal'))->toBe(3);
    Carbon::setTestNow();
});

test('expired listings go back to the seller', function () {
    $seller = traderAt('Warsaw', 100);
    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 2), 2, 50);

    Carbon::setTestNow(now()->addDays((int) config('shop.market.expiry_days'))->addMinute());
    $this->artisan('market:expire')->assertSuccessful();
    Carbon::setTestNow();

    expect($listing->fresh()->status)->toBe(MarketListing::EXPIRED)
        ->and(carried($seller, 'scrap_metal'))->toBe(2);

    expect(fn () => app(TradeOnMarket::class)->buy(traderAt('Warsaw'), $listing))->toThrow(AuthorizationException::class);
});

test('a listing can only be bought once', function () {
    $seller = traderAt('Warsaw', 100);
    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 2), 2, 50);
    $first = traderAt('Warsaw', 300);
    $second = traderAt('Warsaw', 300);

    app(TradeOnMarket::class)->buy($first, $listing);

    expect(fn () => app(TradeOnMarket::class)->buy($second, $listing))->toThrow(AuthorizationException::class, 'Someone got there first');
    expect($second->fresh()->scrip)->toBe(300)
        ->and(carried($second, 'scrap_metal'))->toBe(0)
        ->and(MarketListing::query()->where('buyer_id', $first->id)->count())->toBe(1);
});

test('quest items, own listings and survivors away from a trade post are refused', function () {
    $seller = traderAt('Warsaw', 100);
    $questItem = Item::query()->where('is_quest_item', true)->firstOrFail();
    $seller->inventoryItems()->create(['item_id' => $questItem->id, 'quantity' => 1]);

    expect(fn () => app(TradeOnMarket::class)->list($seller, $questItem, 1, 10))->toThrow(AuthorizationException::class, 'quest item');

    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 1), 1, 10);
    expect(fn () => app(TradeOnMarket::class)->buy($seller, $listing))->toThrow(AuthorizationException::class, 'your own listing');

    $kyivSurvivor = traderAt('Kyiv');
    expect(fn () => app(TradeOnMarket::class)->buy($kyivSurvivor, $listing))->toThrow(AuthorizationException::class, 'only open at trade posts');
});

test('cancelling returns the goods but not the fee', function () {
    $seller = traderAt('Warsaw', 100);
    $listing = app(TradeOnMarket::class)->list($seller, stockTrader($seller, 'scrap_metal', 4), 4, 100);

    app(TradeOnMarket::class)->cancel($seller, $listing);

    expect(carried($seller, 'scrap_metal'))->toBe(4)
        ->and($seller->fresh()->scrip)->toBe(95)
        ->and($listing->fresh()->status)->toBe(MarketListing::CANCELLED);
});

test('the market tab lists, filters, sells and shows recent prices', function () {
    $seller = traderAt('Warsaw', 100);
    stockTrader($seller, 'scrap_metal', 5);
    stockTrader($seller, 'fresh_fish', 2);

    Livewire::actingAs($seller)
        ->test(MarketBoard::class)
        ->set('sellItemId', Item::query()->where('key', 'scrap_metal')->value('id'))
        ->set('sellQuantity', 5)
        ->set('sellPrice', 75)
        ->call('listForSale')
        ->assertHasNoErrors();

    $listing = MarketListing::query()->sole();
    $buyer = traderAt('Warsaw', 300);

    Livewire::actingAs($buyer)
        ->test(MarketBoard::class)
        ->assertSee('Scrap Metal')
        ->set('search', 'fish')
        ->assertDontSee('data-test="market-listing-'.$listing->id.'"', false)
        ->set('search', 'scrap')
        ->assertSee('data-test="market-listing-'.$listing->id.'"', false)
        ->call('buy', $listing->id)
        ->call('showHistory', $listing->item_id);

    expect($listing->fresh()->buyer_id)->toBe($buyer->id)
        ->and(app(TradeOnMarket::class)->recentSales($listing->item)->first()['unit_price'])->toEqual(15.0);

    Livewire::actingAs($buyer)->test(TradeBoard::class)->assertSee('data-test="trade-board-tab-market"', false);
});
