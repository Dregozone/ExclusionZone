<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trade Post Bazaars
    |--------------------------------------------------------------------------
    |
    | Every trade post has a bazaar that buys any item with a base price (set
    | on the admin items page) for scrip, and sells the stock listed below.
    |
    | Selling pays the base price times the sell ratio, so other survivors
    | usually pay more than the bazaar. Each Barter level above 1 adds to the
    | sale price, up to the maximum. Selling a bigger stack at once adds a
    | small bulk bonus for every item after the first, much smaller than what
    | Barter adds.
    |
    | Buying costs the base price times the buy markup, less a discount for
    | each Barter level above 1. Even at the best rates the bazaar never pays
    | more for an item than it charges.
    |
    | Every sale or purchase trains Barter: one XP for each block of scrip
    | below, rounded up.
    |
    */

    'sell_ratio_percent' => (int) env('SHOP_SELL_RATIO_PERCENT', 50),
    'barter_sell_bonus_percent_per_level' => (int) env('SHOP_BARTER_SELL_BONUS_PERCENT_PER_LEVEL', 2),
    'maximum_barter_sell_bonus_percent' => (int) env('SHOP_MAXIMUM_BARTER_SELL_BONUS_PERCENT', 50),
    'bulk_bonus_tenths_percent_per_item' => (int) env('SHOP_BULK_BONUS_TENTHS_PERCENT_PER_ITEM', 5),
    'maximum_bulk_bonus_percent' => (int) env('SHOP_MAXIMUM_BULK_BONUS_PERCENT', 10),

    'buy_markup_percent' => (int) env('SHOP_BUY_MARKUP_PERCENT', 150),
    'barter_buy_discount_percent_per_level' => (int) env('SHOP_BARTER_BUY_DISCOUNT_PERCENT_PER_LEVEL', 1),
    'maximum_barter_buy_discount_percent' => (int) env('SHOP_MAXIMUM_BARTER_BUY_DISCOUNT_PERCENT', 25),

    'scrip_per_barter_xp' => (int) env('SHOP_SCRIP_PER_BARTER_XP', 10),

    /*
    | Gear wear and repair (a scrip sink): every paid work cycle wears each piece of worn gear by
    | this many points of durability out of 100. Broken gear (0) gives no bonuses and doesn't meet
    | an action's gear needs until it is repaired at a trade post. A full repair costs this percent
    | of the item's base price (at least 1 scrip), less for gear that is only partly worn.
    */
    'gear_wear_per_cycle' => (int) env('SHOP_GEAR_WEAR_PER_CYCLE', 1),
    'repair_cost_percent' => (int) env('SHOP_REPAIR_COST_PERCENT', 50),

    /*
    | Market listings at trade posts (see App\Actions\Game\TradeOnMarket). Listing costs a fee (a
    | scrip sink) of this percent of the asking price, at least 1 scrip. Buyers on another continent
    | pay a delivery fee on top and collect the goods after the delivery delay. Unsold listings
    | expire after the given days and the goods go back to the seller.
    */
    'market' => [
        'listing_fee_percent' => (int) env('SHOP_MARKET_LISTING_FEE_PERCENT', 5),
        'delivery_fee_percent' => (int) env('SHOP_MARKET_DELIVERY_FEE_PERCENT', 10),
        'delivery_minutes' => (int) env('SHOP_MARKET_DELIVERY_MINUTES', 30),
        'expiry_days' => (int) env('SHOP_MARKET_EXPIRY_DAYS', 7),
        'max_price' => 100000,
        'recent_sales_shown' => 20,
    ],

    /*
    | Item keys every bazaar keeps in stock, in the order they are shown.
    */
    'stock' => [
        'sealed_rations',
        'clean_water',
        'bandages',
        'wellington_boots',
        'fishing_rod',
        'claw_hammer',
        'crowbar',
        'hard_hat',
        'cooks_apron',
        'soldering_iron',
        'padded_jacket',
        'trail_boots',
        'ghillie_cloak',
        'medic_satchel',
        'gas_mask',
        'hazmat_suit',
        'rusty_pipe',
    ],

];
