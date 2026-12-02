<?php

namespace App;

/**
 * Timed server-wide events. Each one changes the game in the cities it covers until it ends; the
 * sizes of those changes are set in config/world_events.php and copied onto the event when it starts.
 */
enum WorldEventType: string
{
    case RadiationStorm = 'radiation_storm';
    case SupplyDrop = 'supply_drop';
    case FishRun = 'fish_run';
    case RaiderSurge = 'raider_surge';

    public function label(): string
    {
        return match ($this) {
            self::RadiationStorm => 'Radiation storm',
            self::SupplyDrop => 'Supply drop',
            self::FishRun => 'Fish run',
            self::RaiderSurge => 'Raider surge',
        };
    }

    /**
     * What the event does, for the city menu banner, the world map and the radio bulletin.
     */
    public function description(): string
    {
        return match ($this) {
            self::RadiationStorm => 'Radiation hurts more and work runs slower, but scavengers turn up rare finds more often.',
            self::SupplyDrop => 'A supply crate came down. Every survivor in the city can search it once while it lasts.',
            self::FishRun => 'The shoals are running: fishing pays more experience and a bigger catch.',
            self::RaiderSurge => 'Raiders are out in force: more trouble on arrival, but they carry better loot.',
        };
    }

    /**
     * How the event picks the cities it covers: one city, every city on a continent, or every city on
     * a continent with fishing work.
     */
    public function area(): string
    {
        return match ($this) {
            self::SupplyDrop => 'city',
            self::FishRun => 'coast',
            self::RadiationStorm, self::RaiderSurge => 'continent',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::RadiationStorm => 'bolt',
            self::SupplyDrop => 'gift',
            self::FishRun => 'sparkles',
            self::RaiderSurge => 'fire',
        };
    }
}
