<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Recruiting survivors
    |--------------------------------------------------------------------------
    |
    | Every survivor has a link to bring friends in. The rewards are cosmetics nobody can get another way: the rows
    | of premium_cosmetics with a recruiting_reward, which names what earns each one (see PremiumCosmetic). A recruit
    | who becomes a supporter also earns their recruiter a free month of membership.
    |
    | `php artisan referrals:reward` hands them out daily.
    |
    */

    // How long a payment waits before it earns anything, so a refunded one doesn't.
    'refund_hold_days' => 14,

    // How long after their first payment a recruit must still be a supporter to earn the last reward.
    'retained_after_days' => 90,

    // The most free months one survivor can earn in a year.
    'max_free_months_per_year' => 12,

    // How soon after signing up a survivor can still say who sent them.
    'late_code_days' => 30,

];
