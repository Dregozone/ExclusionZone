<?php

namespace App\Actions\Game;

use App\Events\RadioMessageSent;
use App\Models\City;
use App\Models\CityAction;
use App\Models\RadioMessage;
use App\Models\User;
use App\Models\WorldEvent;
use App\WorldEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Start a world event over a city or a continent and announce it on channel 7.
 */
class StartWorldEvent
{
    /**
     * @param  string|null  $area  a city id for a supply drop, or a continent for the others; picked at random when null
     */
    public function __invoke(WorldEventType $type, ?string $area = null, ?int $durationMinutes = null, ?User $startedBy = null): WorldEvent
    {
        [$label, $cityIds] = $this->areaFor($type, $area);

        if ($cityIds === []) {
            throw new InvalidArgumentException("No cities fit a {$type->label()} there.");
        }

        $config = config("world_events.types.{$type->value}");
        $durationMinutes ??= (int) $config['duration_minutes'];

        $event = WorldEvent::query()->create([
            'type' => $type,
            'area_label' => $label,
            'city_ids' => $cityIds,
            'modifiers' => $config['modifiers'],
            'starts_at' => now(),
            'ends_at' => now()->addMinutes(max(1, $durationMinutes)),
            'started_by' => $startedBy?->id,
        ]);

        $this->announce("{$type->label()} over {$label} until ".$event->ends_at->format('H:i').'. '.$type->description());

        return $event;
    }

    /**
     * End an event early and say so on channel 7.
     */
    public function stop(WorldEvent $event): void
    {
        if (! $event->isActive()) {
            return;
        }

        $event->update(['ends_at' => now()]);

        $this->announce("The {$event->type->label()} over {$event->area_label} has passed.");
    }

    /**
     * The continents an event of this type can cover, for the admin form and the random roll.
     *
     * @return list<string>
     */
    public function continentsFor(WorldEventType $type): array
    {
        return City::query()
            ->with('country:id,continent')
            ->when($type->area() === 'coast', fn (Builder $query) => $query->whereIn('id', $this->fishingCityIds()))
            ->get()
            ->pluck('country.continent')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array{0: string, 1: list<int>}
     */
    private function areaFor(WorldEventType $type, ?string $area): array
    {
        if ($type->area() === 'city') {
            $city = $area === null
                ? City::query()->inRandomOrder()->first()
                : City::query()->find((int) $area);

            return $city === null ? ['nowhere', []] : [$city->city, [$city->id]];
        }

        $continent = $area ?? Arr::random($this->continentsFor($type) ?: ['']);

        $cityIds = City::query()
            ->whereHas('country', fn (Builder $query) => $query->where('continent', $continent))
            ->when($type->area() === 'coast', fn (Builder $query) => $query->whereIn('id', $this->fishingCityIds()))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return [$type->area() === 'coast' ? "the {$continent} coast" : $continent, $cityIds];
    }

    /**
     * @return list<int>
     */
    private function fishingCityIds(): array
    {
        return CityAction::query()
            ->where('skill_key', config('world_events.types.fish_run.modifiers.skill_key'))
            ->distinct()
            ->pluck('city_id')
            ->all();
    }

    private function announce(string $body): void
    {
        $bulletin = RadioMessage::query()->create([
            'user_id' => null,
            'body' => $body,
            'is_announcement' => true,
        ]);

        // broadcast() sends when its pending broadcast is destroyed, so that has to happen inside rescue().
        rescue(function () use ($bulletin): void {
            broadcast(new RadioMessageSent($bulletin));
        }, report: false);
    }
}
