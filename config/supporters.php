<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supporter membership
    |--------------------------------------------------------------------------
    |
    | What survivors can pay to support the Zone, in the smallest unit of the currency in config/cashier.php
    | (pence for GBP). These are the only place prices are set: they are sent to Stripe at checkout, so nothing
    | has to be created there. Changing one affects new supporters only; running memberships keep their price.
    |
    | Supporters only ever receive cosmetics (the premium_cosmetics table). Nothing here may change stats,
    | timers, rewards or prices in the game.
    |
    */

    'prices' => [
        'monthly' => (int) env('SUPPORTER_PRICE_MONTHLY', 300),
        'yearly' => (int) env('SUPPORTER_PRICE_YEARLY', 3000),
        'lifetime' => (int) env('SUPPORTER_PRICE_LIFETIME', 7500),
    ],

    // Days a membership stays active after its paid period, so a renewal that takes a while doesn't interrupt it.
    'grace_days' => (int) env('SUPPORTER_GRACE_DAYS', 3),

    // How many complete looks a supporter can save.
    'preset_slots' => 3,

];
