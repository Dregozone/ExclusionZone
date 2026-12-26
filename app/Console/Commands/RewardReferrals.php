<?php

namespace App\Console\Commands;

use App\Actions\Recruiting\GiveRecruitingRewards;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('referrals:reward')]
#[Description('Give survivors the cosmetics and free months their recruits have earned them')]
class RewardReferrals extends Command
{
    public function handle(GiveRecruitingRewards $giveRecruitingRewards): int
    {
        $this->info("Rewarded {$giveRecruitingRewards()} milestones.");

        return self::SUCCESS;
    }
}
