@props([
    'label',
    'value',
    'maximum' => 100,
    'tone' => 'ok',
    'reading' => null,
    'caption' => null,
    'compact' => false,
    'status' => null,
])

@php
    $percent = (int) round($value / max(1, $maximum) * 100);
    $toneClass = match ($tone) {
        'danger' => 'text-red-400',
        'warn' => 'text-amber-400',
        default => 'text-emerald-400',
    };
    $toneIcon = match ($tone) {
        'danger' => '▲▲',
        'warn' => '▲',
        default => null,
    };
@endphp

<div {{ $attributes->class(['grid gap-1.5']) }} @if ($status) title="{{ $status }}" @endif>
    @if ($status)
        <span class="sr-only">{{ $label }}: {{ $status }} · {{ $value }} / {{ $maximum }}</span>
    @endif
    <div @class(['flex items-baseline justify-between', 'gap-1' => $compact, 'gap-3' => ! $compact])>
        <p @class(['ez-label', 'min-w-0 truncate !text-[9px] !tracking-[0.1em] sm:!text-[10px] sm:!tracking-[0.16em]' => $compact])>{{ $label }}</p>
        <p @if ($status) aria-hidden="true" @endif @class(['font-mono tabular-nums text-ez-ink', 'shrink-0 whitespace-nowrap text-[11px] tracking-tight sm:text-xs sm:tracking-normal' => $compact, 'text-sm' => ! $compact])>
            @if ($toneIcon)
                <span @class([$toneClass, 'tracking-[-0.2em]' => $compact]) aria-hidden="true">{{ $toneIcon }}</span>
            @endif
            {{ $reading ?? "{$value} / {$maximum}" }}
        </p>
    </div>
    <div
        @class(['ez-meter', '!h-2' => $compact])
        role="meter"
        aria-label="{{ $label }}"
        aria-valuemin="0"
        aria-valuemax="{{ $maximum }}"
        aria-valuenow="{{ $value }}"
        aria-valuetext="{{ $reading ?? "{$value} of {$maximum}" }}{{ $status ? ", {$status}" : '' }}"
    >
        <div class="ez-meter-fill {{ $toneClass }}" style="width: {{ $percent }}%"></div>
    </div>
    @if ($status && $compact && $tone !== 'ok')
        {{-- The state in words, so it is never shown by colour alone --}}
        <p class="truncate font-mono text-[9px] uppercase tracking-wider sm:text-[10px] {{ $toneClass }}" aria-hidden="true" data-test="meter-status">{{ $status }}</p>
    @endif
    @if ($caption)
        <p @class(['text-xs', 'text-ez-muted' => $tone === 'ok', $toneClass => $tone !== 'ok'])>{{ $caption }}</p>
    @endif
</div>
