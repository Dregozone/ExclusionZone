<?php

return [

    /*
    |--------------------------------------------------------------------------
    | First day
    |--------------------------------------------------------------------------
    |
    | Newly registered survivors are walked through a "First Day" quest chain. Each step completes from
    | the real action and pays a small reward. 'tab' is the PDA tab the step needs, which is highlighted
    | while the step is current (null: the step happens on the city menu itself).
    |
    */

    'quest_name' => 'First Day',

    'steps' => [
        'start_loop' => ['tab' => null, 'reward_scrip' => 10, 'reward_item' => null],
        'finish_cycle' => ['tab' => null, 'reward_scrip' => 10, 'reward_item' => null],
        'eat' => ['tab' => 'pack', 'reward_scrip' => 10, 'reward_item' => 'hard_hat'],
        'equip' => ['tab' => 'gear', 'reward_scrip' => 15, 'reward_item' => null],
        'travel' => ['tab' => null, 'reward_scrip' => 20, 'reward_item' => null],
        'bazaar_sell' => ['tab' => 'bazaar', 'reward_scrip' => 50, 'reward_item' => 'trail_boots'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast first win
    |--------------------------------------------------------------------------
    |
    | A new survivor's first work cycle takes at most this long, always drops the starter item, and tops
    | up the skill's XP so it levels up on the spot.
    |
    */

    'first_cycle_seconds' => 30,

    'starter_item' => 'borscht',

    'starter_item_quantity' => 2,

];
