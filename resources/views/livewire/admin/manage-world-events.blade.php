<section class="w-full">
    <div class="mb-6">
        <p class="ez-label !text-amber-400">{{ __('Admin console') }}</p>
        <flux:heading size="xl" class="ez-display !text-4xl !font-normal sm:!text-5xl">{{ __('World Events') }}</flux:heading>
        <flux:text class="mt-1">
            {{ __('Timed events announced on channel 7. The scheduler starts a random one every :hours hours while fewer than :max are running.', ['hours' => config('world_events.interval_hours'), 'max' => config('world_events.max_active')]) }}
        </flux:text>
    </div>

    <form wire:submit="start" class="ez-panel mb-6 grid gap-4 p-4 sm:grid-cols-4 sm:items-end" data-test="start-world-event">
        <flux:select wire:model.live="type" :label="__('Event')">
            @foreach (\App\WorldEventType::cases() as $eventType)
                <flux:select.option value="{{ $eventType->value }}">{{ $eventType->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="area" :label="\App\WorldEventType::from($type)->area() === 'city' ? __('City') : __('Continent')">
            <flux:select.option value="">{{ __('Random') }}</flux:select.option>
            @foreach ($this->areaOptions as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input type="number" wire:model="durationMinutes" min="1" max="1440" :label="__('Minutes')" :placeholder="(string) config('world_events.types.'.$type.'.duration_minutes')" />

        <flux:button type="submit" variant="primary">{{ __('Start event') }}</flux:button>

        <flux:text class="sm:col-span-4">{{ \App\WorldEventType::from($type)->description() }}</flux:text>
    </form>

    <div class="ez-panel mb-6 overflow-hidden">
        <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('Running now') }}</p>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-zinc-800">
                @forelse ($this->activeEvents as $event)
                    <tr wire:key="active-event-{{ $event->id }}" data-test="active-world-event-{{ $event->id }}">
                        <td class="px-4 py-3 font-medium text-white">{{ $event->type->label() }}</td>
                        <td class="px-4 py-3 text-zinc-400">{{ $event->area_label }} · {{ trans_choice(':count city|:count cities', count($event->city_ids)) }}</td>
                        <td class="px-4 py-3 text-zinc-400 max-md:hidden">{{ __('Ends :time', ['time' => $event->ends_at->diffForHumans()]) }} · {{ $event->startedBy?->name ?? __('Scheduler') }}</td>
                        <td class="px-4 py-3 text-right">
                            <flux:button size="sm" variant="danger" wire:click="stop({{ $event->id }})" wire:confirm="{{ __('Stop this event now?') }}">{{ __('Stop') }}</flux:button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-6 text-center text-zinc-500">{{ __('No world events running.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($this->recentEvents->isNotEmpty())
        <div class="ez-panel overflow-hidden">
            <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('Recently ended') }}</p>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-zinc-800">
                    @foreach ($this->recentEvents as $event)
                        <tr wire:key="recent-event-{{ $event->id }}" class="opacity-70">
                            <td class="px-4 py-3 text-zinc-300">{{ $event->type->label() }}</td>
                            <td class="px-4 py-3 text-zinc-400">{{ $event->area_label }}</td>
                            <td class="px-4 py-3 text-zinc-500 max-md:hidden">{{ $event->starts_at->format('d M H:i') }} – {{ $event->ends_at->format('H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
