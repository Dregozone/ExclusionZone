<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Daily contracts
    |--------------------------------------------------------------------------
    |
    | Each survivor gets three contracts a day: an easy one (work cycles of an action they can do
    | where they stand), a medium one (sell goods at any bazaar) and one that needs travel. Days
    | turn over at midnight in this timezone, the same day the daily stats use.
    |
    */

    'timezone' => 'Europe/London',

    'easy' => [
        'cycles' => 10,
        'reward_scrip' => 40,
        'reward_xp' => 60,
    ],

    'medium' => [
        'bazaar_scrip' => 150,
        'reward_scrip' => 60,
        'reward_xp' => 90,
    ],

    'travel' => [
        'legs' => 3,
        'reward_scrip' => 80,
        'reward_xp' => 120,
        'reward_skill' => 'survival',
    ],

    /*
    |--------------------------------------------------------------------------
    | Streak bonus
    |--------------------------------------------------------------------------
    |
    | Finishing all three in a day adds a day to the survivor's streak and pays this much scrip for each
    | day of it, up to the cap. Missing a day starts the streak again from one.
    |
    */

    'streak_bonus_scrip_per_day' => 25,

    'streak_cap_days' => 7,

];
