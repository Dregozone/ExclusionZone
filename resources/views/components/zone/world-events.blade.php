@props([
    'events',
    'showArea' => true,
])

{{-- Timed world events: a banner per event, with what it does and when it ends. --}}
@if ($events->isNotEmpty())
    <div {{ $attributes->class(['space-y-2']) }} data-test="world-events">
        @foreach ($events as $event)
            <div class="flex items-start gap-3 rounded-sm border border-amber-400/50 bg-amber-950/40 px-4 py-3" data-test="world-event-{{ $event->type->value }}">
                <flux:icon :name="$event->type->icon()" variant="mini" class="mt-0.5 shrink-0 text-amber-300" />
                <div class="min-w-0 flex-1">
                    <p class="font-mono text-[11px] uppercase tracking-[0.2em] text-amber-300">
                        {{ $event->type->label() }}@if ($showArea) · {{ $event->area_label }}@endif
                        <span class="normal-case tracking-normal text-amber-200/70">· ends {{ $event->ends_at->diffForHumans() }}</span>
                    </p>
                    <p class="mt-1 text-sm text-ez-ink">{{ $event->type->description() }}</p>
                </div>
            </div>
        @endforeach
    </div>
@endif
