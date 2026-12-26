<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('weather:roll')->hourly();
// Locks expire (in minutes) rather than after the default day, so a run cut off part-way (an
// instance put to sleep or replaced on Laravel Cloud, say) can't stop that job until tomorrow.
// The work loop stays every minute: settling it later than a cycle's end isn't yet proven to give
// the same results (the next cycle's weather, contracts, rest and queued actions read the clock).
Schedule::command('work:advance-loops')->everyMinute()->withoutOverlapping(5);
Schedule::command('world-events:start')->cron('7 */'.max(1, min(23, (int) config('world_events.interval_hours'))).' * * *')->withoutOverlapping(30);
Schedule::command('market:expire')->hourly()->withoutOverlapping(30);
Schedule::command('boss-contracts:open')->cron('13 */'.max(1, min(23, (int) config('boss_contracts.interval_hours'))).' * * *')->withoutOverlapping(30);
Schedule::command('referrals:reward')->dailyAt('04:07')->withoutOverlapping(30);
Schedule::command('supporters:grant-rewards')->dailyAt('04:17')->withoutOverlapping(30);
