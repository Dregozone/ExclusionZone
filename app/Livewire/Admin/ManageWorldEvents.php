<?php

namespace App\Livewire\Admin;

use App\Actions\Game\StartWorldEvent;
use App\Models\City;
use App\Models\User;
use App\Models\WorldEvent;
use App\WorldEventType;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admins start and stop world events by hand, next to the random ones the scheduler starts.
 */
#[Title('World Events')]
class ManageWorldEvents extends Component
{
    public string $type = 'radiation_storm';

    /**
     * A city id for a supply drop, or a continent for the other types. Empty picks one at random.
     */
    public string $area = '';

    public ?int $durationMinutes = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function updatedType(): void
    {
        $this->reset('area', 'durationMinutes');
    }

    /**
     * @return Collection<int, WorldEvent>
     */
    #[Computed]
    public function activeEvents(): Collection
    {
        return WorldEvent::query()->activeAt()->with('startedBy:id,name')->orderBy('ends_at')->get();
    }

    /**
     * @return Collection<int, WorldEvent>
     */
    #[Computed]
    public function recentEvents(): Collection
    {
        return WorldEvent::query()->where('ends_at', '<=', now())->with('startedBy:id,name')->latest('ends_at')->limit(10)->get();
    }

    /**
     * The places the chosen type can cover, keyed by the value the form sends.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function areaOptions(): array
    {
        $type = WorldEventType::tryFrom($this->type) ?? WorldEventType::RadiationStorm;

        if ($type->area() === 'city') {
            return City::query()->orderBy('city')->pluck('city', 'id')->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all();
        }

        return collect(app(StartWorldEvent::class)->continentsFor($type))->mapWithKeys(fn (string $continent): array => [$continent => $continent])->all();
    }

    public function start(StartWorldEvent $startWorldEvent): void
    {
        $validated = $this->validate([
            'type' => ['required', Rule::enum(WorldEventType::class)],
            'area' => ['nullable', 'string', Rule::in(array_keys($this->areaOptions))],
            'durationMinutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        /** @var User $admin */
        $admin = auth()->user();

        try {
            $event = $startWorldEvent(WorldEventType::from($validated['type']), $validated['area'] ?: null, $validated['durationMinutes'], $admin);
        } catch (InvalidArgumentException $exception) {
            $this->addError('area', $exception->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: "{$event->type->label()} started over {$event->area_label}.");
        $this->reset('area', 'durationMinutes');
        unset($this->activeEvents);
    }

    public function stop(int $worldEventId, StartWorldEvent $startWorldEvent): void
    {
        $event = WorldEvent::query()->findOrFail($worldEventId);
        $startWorldEvent->stop($event);

        Flux::toast(variant: 'success', text: "{$event->type->label()} over {$event->area_label} stopped.");
        unset($this->activeEvents, $this->recentEvents);
    }
}
