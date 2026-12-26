<?php

namespace App;

/**
 * What a recruit can do to earn their recruiter a reward. Each counts once per recruit.
 */
enum ReferralMilestone: string
{
    case Finished = 'finished';
    case Paid = 'paid';
    case Retained = 'retained';
}
