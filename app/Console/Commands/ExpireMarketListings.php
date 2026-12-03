<?php

namespace App\Console\Commands;

use App\Actions\Game\TradeOnMarket;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('market:expire')]
#[Description('Return the goods of expired market listings to their sellers')]
class ExpireMarketListings extends Command
{
    public function handle(TradeOnMarket $tradeOnMarket): int
    {
        $this->info("Expired {$tradeOnMarket->expireListings()} market listings.");

        return self::SUCCESS;
    }
}
