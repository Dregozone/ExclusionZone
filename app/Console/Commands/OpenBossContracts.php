<?php

namespace App\Console\Commands;

use App\Actions\Game\FightBossContract;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('boss-contracts:open')]
#[Description('Close combat contracts that ran out, then open one on a random boss unless enough are already open')]
class OpenBossContracts extends Command
{
    public function handle(FightBossContract $fightBossContract): int
    {
        $closed = $fightBossContract->closeExpired();

        if ($closed > 0) {
            $this->info("Closed {$closed} expired ".str('contract')->plural($closed).'.');
        }

        if (! config('boss_contracts.enabled')) {
            $this->info('Combat contracts are turned off.');

            return self::SUCCESS;
        }

        $contract = $fightBossContract->openScheduled();

        $this->info($contract === null
            ? 'No contract opened: enough are open, or no boss is free.'
            : "Opened a contract on the {$contract->enemy->name} in {$contract->city->city}.");

        return self::SUCCESS;
    }
}
