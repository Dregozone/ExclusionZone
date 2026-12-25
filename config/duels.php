<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Duels
    |--------------------------------------------------------------------------
    |
    | Two survivors at the same trade post can agree to a duel. It is fought at
    | once with the ordinary combat rules (config/combat.php): each side's best
    | combat skill, held weapon and worn armour. Both start with the duel health
    | below, so real health, items and scrip are never at stake. The loser needs
    | a short recovery before they can work or travel again.
    |
    */

    'health' => (int) env('DUELS_HEALTH', 100),

    // If both are still standing after this many rounds, whoever has more duel health left wins.
    'maximum_rounds' => (int) env('DUELS_MAXIMUM_ROUNDS', 60),

    'request_minutes' => (int) env('DUELS_REQUEST_MINUTES', 5),

    'loser_recovery_minutes' => (int) env('DUELS_LOSER_RECOVERY_MINUTES', 3),

    // After a refusal, how long before the same survivor can be challenged by the same challenger again.
    'refusal_cooldown_minutes' => (int) env('DUELS_REFUSAL_COOLDOWN_MINUTES', 30),

    /*
    | An Elo-style ladder. Everyone starts at 1000 (the users.duel_rating default). The k factor is the
    | most one duel can move a rating. Only the first few duels between the same two survivors in 24 hours
    | are rated, so nobody can climb by beating a friend over and over.
    */
    'rating' => [
        'k_factor' => (int) env('DUELS_RATING_K_FACTOR', 32),
        'rated_duels_per_pair_per_day' => (int) env('DUELS_RATED_PER_PAIR_PER_DAY', 3),
    ],

];
