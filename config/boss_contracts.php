<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Combat contracts
    |--------------------------------------------------------------------------
    |
    | Every this-many hours the scheduler opens a contract on one boss whose city has none, unless as
    | many as max_active are already open. Each contract lasts duration_hours. Every survivor fighting
    | the boss wears down the same health; when it falls, everyone who hurt it is paid once. Admins
    | flag bosses, and open or close contracts by hand, on the Enemies page.
    |
    */

    'enabled' => (bool) env('BOSS_CONTRACTS_ENABLED', true),

    'interval_hours' => (int) env('BOSS_CONTRACTS_INTERVAL_HOURS', 24),

    'duration_hours' => (int) env('BOSS_CONTRACTS_DURATION_HOURS', 24),

    'max_active' => 1,

    /*
    | How many top contributors, and past kills, the city menu's kill board shows.
    */
    'board_size' => 5,

    'recent_kills_shown' => 3,

];
