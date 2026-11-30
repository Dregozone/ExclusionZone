<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Experience curve
    |--------------------------------------------------------------------------
    |
    | XP needed within a level to reach the next one: floor(base × level^exponent), and at least 1.
    | With base 25 and exponent 1.65 the first ten levels take about as long as they used to
    | (level × 100), while level 50 needs roughly three times as much.
    |
    */

    'xp_base' => (float) env('PROGRESSION_XP_BASE', 25),

    'xp_exponent' => (float) env('PROGRESSION_XP_EXPONENT', 1.65),

    /*
    |--------------------------------------------------------------------------
    | Tier milestones
    |--------------------------------------------------------------------------
    |
    | The level a skill tier starts at, and its name (see the skill_level_rules table). Reaching one
    | is celebrated with a toast and a radio announcement, and earns a title the survivor can display.
    | Novice (levels 1 to 9) isn't a milestone: everyone starts there.
    |
    */

    'tiers' => [
        10 => 'Trained',
        25 => 'Veteran',
        50 => 'Expert',
    ],

];
