<?php

namespace App\Console\Commands;

use App\Actions\Game\StartWorldEvent;
use App\Models\WorldEvent;
use App\WorldEventType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('world-events:start')]
#[Description('Start a random world event, unless world events are off or enough are already running')]
class StartRandomWorldEvent extends Command
{
    public function handle(StartWorldEvent $startWorldEvent): int
    {
        if (! config('world_events.enabled')) {
            $this->info('World events are turned off.');

            return self::SUCCESS;
        }

        if (WorldEvent::query()->activeAt()->count() >= (int) config('world_events.max_active')) {
            $this->info('Enough world events are already running.');

            return self::SUCCESS;
        }

        try {
            $event = $startWorldEvent($this->randomType());
        } catch (InvalidArgumentException $exception) {
            $this->warn($exception->getMessage());

            return self::SUCCESS;
        }

        $this->info("Started a {$event->type->label()} over {$event->area_label}.");

        return self::SUCCESS;
    }

    /**
     * Pick a type by the weights in config/world_events.php.
     */
    private function randomType(): WorldEventType
    {
        $weights = collect(WorldEventType::cases())
            ->mapWithKeys(fn (WorldEventType $type): array => [$type->value => max(0, (int) config("world_events.types.{$type->value}.weight", 1))]);
        $roll = random_int(1, max(1, $weights->sum()));

        foreach ($weights as $type => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return WorldEventType::from($type);
            }
        }

        return WorldEventType::RadiationStorm;
    }
}
