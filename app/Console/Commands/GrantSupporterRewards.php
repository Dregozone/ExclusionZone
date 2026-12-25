<?php

namespace App\Console\Commands;

use App\Actions\Supporter\GrantSupporterCosmetics;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('supporters:grant-rewards')]
#[Description('Give active supporters cosmetics they have earned since, such as a new season\'s outfit')]
class GrantSupporterRewards extends Command
{
    public function handle(GrantSupporterCosmetics $grantSupporterCosmetics): int
    {
        $granted = 0;

        User::query()->activeSupporters()->each(function (User $user) use ($grantSupporterCosmetics, &$granted): void {
            $granted += $grantSupporterCosmetics($user);
        });

        $this->info("Handed out {$granted} cosmetics.");

        return self::SUCCESS;
    }
}
