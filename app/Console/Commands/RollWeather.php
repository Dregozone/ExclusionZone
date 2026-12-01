<?php

namespace App\Console\Commands;

use App\Actions\Game\RollCityWeather;
use App\Models\City;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('weather:roll')]
#[Description('Roll new weather for every city from its rain chance')]
class RollWeather extends Command
{
    /**
     * Where the time of the last finished run is kept, so the daily stats can tell if the scheduler stopped.
     */
    public const LAST_FINISHED_CACHE_KEY = 'scheduler:weather-roll:last-finished-at';

    /**
     * Execute the console command.
     */
    public function handle(RollCityWeather $rollCityWeather): int
    {
        $cityCount = 0;

        City::query()->each(function (City $city) use ($rollCityWeather, &$cityCount): void {
            $rollCityWeather($city);
            $cityCount++;
        });

        Cache::forever(self::LAST_FINISHED_CACHE_KEY, now()->toIso8601String());

        $this->info("Weather rolled for {$cityCount} cities.");

        return self::SUCCESS;
    }
}
