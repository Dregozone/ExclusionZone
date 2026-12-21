<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Crews
    |--------------------------------------------------------------------------
    |
    | The most survivors one crew can hold, and the longest a crew's name can be.
    | Withdrawal limits on the shared stash are set by each crew's leader.
    |
    */

    'max_members' => (int) env('CREW_MAX_MEMBERS', 10),

    'name_max_length' => 40,
];
