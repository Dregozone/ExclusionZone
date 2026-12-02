<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Radio flood protection
    |--------------------------------------------------------------------------
    |
    | How many messages one survivor may send on channel 7 per minute, and how long the same message
    | can't be sent twice in a row.
    |
    */

    'messages_per_minute' => (int) env('RADIO_MESSAGES_PER_MINUTE', 5),

    'duplicate_window_seconds' => 60,

    /*
    |--------------------------------------------------------------------------
    | Who's here
    |--------------------------------------------------------------------------
    |
    | The city menu lists survivors in the same city who were active in the last this-many minutes,
    | up to the limit, so survivors notice each other and can trade face to face.
    |
    */

    'whos_here_minutes' => 15,

    'whos_here_limit' => 12,

    /*
    |--------------------------------------------------------------------------
    | Mute lengths
    |--------------------------------------------------------------------------
    |
    | The durations, in minutes, a moderator can pick when muting a survivor from the radio.
    |
    */

    'mute_durations' => [
        15 => '15 minutes',
        60 => '1 hour',
        1440 => '1 day',
        10080 => '1 week',
    ],

];
