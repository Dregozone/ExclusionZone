<?php

namespace App;

/**
 * Game events logged for the daily stats, because their own rows don't outlive them.
 */
enum ActivityType: string
{
    case LoopStarted = 'loop_started';
    case CyclePaid = 'cycle_paid';
    case TravelLeg = 'travel_leg';
    case Death = 'death';
    case BazaarSale = 'bazaar_sale';
}
