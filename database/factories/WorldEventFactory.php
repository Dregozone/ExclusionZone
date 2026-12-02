<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\WorldEvent;
use App\WorldEventType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorldEvent>
 */
class WorldEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => WorldEventType::FishRun,
            'area_label' => 'Europe',
            'city_ids' => [City::query()->value('id')],
            'modifiers' => config('world_events.types.fish_run.modifiers'),
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
        ];
    }

    /**
     * An event of the given type over the given cities, with the type's configured modifiers.
     *
     * @param  list<int>  $cityIds
     */
    public function ofType(WorldEventType $type, array $cityIds): static
    {
        return $this->state([
            'type' => $type,
            'city_ids' => $cityIds,
            'modifiers' => config("world_events.types.{$type->value}.modifiers"),
        ]);
    }

    public function ended(): static
    {
        return $this->state([
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHour(),
        ]);
    }
}
