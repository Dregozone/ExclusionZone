<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Random world events
    |--------------------------------------------------------------------------
    |
    | Every this-many hours the scheduler starts one random event, unless as many as max_active are
    | already running. Admins can also start and stop events by hand on the World Events page.
    |
    */

    'enabled' => (bool) env('WORLD_EVENTS_ENABLED', true),

    'interval_hours' => (int) env('WORLD_EVENTS_INTERVAL_HOURS', 4),

    'max_active' => 2,

    /*
    |--------------------------------------------------------------------------
    | Event types
    |--------------------------------------------------------------------------
    |
    | How long each event lasts, how likely the scheduler is to pick it (weight), and its modifiers.
    | The modifiers are copied onto the event when it starts, so changing them here only affects
    | events that start afterwards.
    |
    */

    'types' => [

        'radiation_storm' => [
            'duration_minutes' => 120,
            'weight' => 3,
            'modifiers' => [
                // Extra radiation damage on every work cycle and arrival, before radiation protection.
                'radiation_damage_bonus' => 2,
                'work_timer_increase_percent' => 15,
                // Chance per scavenging cycle of a bonus rare find from the list below.
                'rare_find_chance_percent' => 20,
                'rare_find_item_keys' => ['rare_components', 'metal_parts', 'weapon_scraps', 'armor_plates', 'field_medkits'],
            ],
        ],

        'supply_drop' => [
            'duration_minutes' => 90,
            'weight' => 2,
            'modifiers' => [
                'loot' => [
                    ['item_key' => 'sealed_rations', 'quantity' => 3],
                    ['item_key' => 'field_medkits', 'quantity' => 1],
                    ['item_key' => 'fuel_cells', 'quantity' => 2],
                ],
                'scrip' => 25,
            ],
        ],

        'fish_run' => [
            'duration_minutes' => 120,
            'weight' => 3,
            'modifiers' => [
                'skill_key' => 'fishing',
                'xp_bonus_percent' => 50,
                'yield_bonus_percent' => 100,
            ],
        ],

        'raider_surge' => [
            'duration_minutes' => 90,
            'weight' => 2,
            'modifiers' => [
                // Added to each city's trouble chance on arrival (capped at 100).
                'trouble_chance_bonus_percent' => 25,
                'trouble_loot_bonus_percent' => 100,
            ],
        ],

    ],

];
