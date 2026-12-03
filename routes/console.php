<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('weather:roll')->hourly();
Schedule::command('work:advance-loops')->everyMinute()->withoutOverlapping();
Schedule::command('market:expire')->hourly()->withoutOverlapping();
