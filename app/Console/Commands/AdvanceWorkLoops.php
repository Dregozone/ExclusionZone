<?php

namespace App\Console\Commands;

use App\Actions\Game\AdvanceWorkLoop;
use App\Models\UserWork;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('work:advance-loops')]
#[Description('Pay out finished work cycles for every player, including those who are away')]
class AdvanceWorkLoops extends Command
{
    /**
     * Where the time of the last finished run is kept, so the daily stats can tell if the scheduler stopped.
     */
    public const LAST_FINISHED_CACHE_KEY = 'scheduler:work-advance-loops:last-finished-at';

    /**
     * Execute the console command.
     */
    public function handle(AdvanceWorkLoop $advanceWorkLoop): int
    {
        $playerCount = 0;

        UserWork::query()
            ->with('user')
            ->where('work_type', 'city_action')
            ->where('available_at', '<=', now())
            ->each(function (UserWork $work) use ($advanceWorkLoop, &$playerCount): void {
                rescue(fn () => $advanceWorkLoop($work->user));
                $playerCount++;
            });

        Cache::forever(self::LAST_FINISHED_CACHE_KEY, now()->toIso8601String());

        $this->info("Work loops advanced for {$playerCount} players.");

        return self::SUCCESS;
    }
}
