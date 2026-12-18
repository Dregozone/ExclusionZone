<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('weather:roll')->hourly();
Schedule::command('work:advance-loops')->everyMinute()->withoutOverlapping();
Schedule::command('world-events:start')->cron('7 */'.max(1, min(23, (int) config('world_events.interval_hours'))).' * * *')->withoutOverlapping();
Schedule::command('market:expire')->hourly()->withoutOverlapping();
Schedule::command('boss-contracts:open')->cron('13 */'.max(1, min(23, (int) config('boss_contracts.interval_hours'))).' * * *')->withoutOverlapping();
