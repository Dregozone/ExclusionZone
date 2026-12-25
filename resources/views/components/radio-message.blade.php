@props([
    'message',
    'isOwn' => false,
    'compact' => false,
    'canHide' => false,
    'canMute' => false,
])

{{-- Radio traffic reads like a phosphor terminal log; your own transmissions sit right in signal teal. --}}
@if ($message->is_announcement && $message->user_id === null)
    {{-- A world event bulletin from the Zone itself, not from a survivor --}}
    <p {{ $attributes->class(['rounded-sm border border-amber-400/40 bg-amber-950/30 px-3 py-1.5 text-center font-mono text-[11px] text-amber-200']) }} data-test="radio-bulletin">
        <span class="uppercase tracking-wider text-amber-300">Zone bulletin ·</span> {{ $message->body }}
    </p>
@elseif ($message->is_announcement)
    <p {{ $attributes->class(['flex items-center justify-center gap-2 py-1 text-center font-mono text-[11px] uppercase tracking-wider text-amber-300']) }} data-test="radio-announcement">
        <flux:icon.trophy variant="micro" class="shrink-0" />
        <span>{{ $message->user?->name ?? 'A survivor' }} {{ $message->body }}</span>
    </p>
@else
<div {{ $attributes->class([
    'flex items-end gap-2',
    'flex-row-reverse' => $isOwn,
]) }}>
    <flux:avatar
        :name="$message->user?->name ?? 'Unknown'"
        color="auto"
        size="xs"
        circle
        class="shrink-0"
    />

    <div @class([
        'max-w-[85%] min-w-0 border',
        'px-2.5 py-1' => $compact,
        'px-3 py-1.5' => ! $compact,
        'rounded-sm border-emerald-400/40 bg-emerald-950/60' => $isOwn,
        'rounded-sm border-zinc-700 border-l-2 border-l-ez-phosphor/60 bg-zinc-950/80' => ! $isOwn,
    ])>
        <p @class([
            'flex items-baseline gap-2 font-mono text-[10px] uppercase tracking-wider',
            'justify-end text-emerald-300' => $isOwn,
            'text-ez-phosphor' => ! $isOwn,
        ])>
            <span class="truncate">
                @if ($message->user)
                    <a href="{{ route('survivors.show', $message->user) }}" class="hover:underline" wire:navigate><x-survivor-name :user="$message->user" /></a>
                @else
                    Unknown
                @endif
                @if ($message->user?->display_title) <span class="normal-case tracking-normal text-amber-300/90" data-test="radio-title">· {{ $message->user->display_title }}</span>@endif
                @if ($message->relationLoaded('city') && $message->city) <span class="normal-case tracking-normal text-sky-300/90" data-test="radio-local-tag">· {{ $message->city->city }} local</span>@endif
                @if ($message->relationLoaded('crew') && $message->crew) <span class="normal-case tracking-normal text-violet-300" data-test="radio-crew-tag">· [{{ $message->crew->tag }}] crew</span>@endif
            </span>
            <time class="shrink-0 text-zinc-500 normal-case tracking-normal" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format($compact ? 'H:i' : 'd M, H:i') }}</time>
        </p>
        <p @class([
            'whitespace-pre-line break-words',
            'text-ez-ink' => $isOwn,
            'ez-phosphor' => ! $isOwn,
            'text-xs' => $compact,
            'text-sm' => ! $compact,
            'italic' => $message->premium_cosmetic_id !== null,
        ])>{{ $message->premium_cosmetic_id === null ? $message->body : "* {$message->user?->name} {$message->body} *" }}</p>

        @unless ($isOwn && ! $canHide)
            {{-- Report for everyone; hide and mute for moderators. --}}
            <div x-data="{ muting: false }" class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[9px] uppercase tracking-wider text-zinc-500" data-test="radio-message-controls">
                @unless ($isOwn)
                    <button type="button" wire:click="reportMessage({{ $message->id }})" wire:confirm="Report this message to the admins?" class="hover:text-amber-300" data-test="radio-report-{{ $message->id }}">Report</button>
                @endunless
                @if ($canHide)
                    <button type="button" wire:click="hideMessage({{ $message->id }})" wire:confirm="Hide this message for everyone?" class="hover:text-red-300" data-test="radio-hide-{{ $message->id }}">Hide</button>
                @endif
                @if ($canMute && ! $isOwn)
                    <button type="button" @click="muting = ! muting" class="hover:text-red-300" :aria-expanded="muting.toString()" data-test="radio-mute-{{ $message->id }}">Mute sender</button>
                    <form x-show="muting" x-cloak class="flex w-full flex-wrap items-center gap-1.5 normal-case tracking-normal"
                        x-data="{ minutes: {{ array_key_first(config('radio.mute_durations')) }}, reason: '' }"
                        @submit.prevent="$wire.muteSender({{ $message->id }}, Number(minutes), reason); muting = false">
                        <label class="sr-only" for="mute-length-{{ $message->id }}">Mute length</label>
                        <select id="mute-length-{{ $message->id }}" x-model="minutes" class="rounded-sm border border-zinc-700 bg-zinc-950 px-1.5 py-1 text-[11px] text-zinc-200">
                            @foreach (config('radio.mute_durations') as $minutes => $label)
                                <option value="{{ $minutes }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <label class="sr-only" for="mute-reason-{{ $message->id }}">Reason</label>
                        <input id="mute-reason-{{ $message->id }}" x-model="reason" required maxlength="255" placeholder="Reason (they'll see it)" class="min-w-0 flex-1 rounded-sm border border-zinc-700 bg-zinc-950 px-1.5 py-1 text-[11px] text-zinc-200">
                        <button type="submit" class="rounded-sm border border-red-500/50 px-2 py-1 text-[11px] text-red-300 hover:bg-red-950">Mute</button>
                    </form>
                @endif
            </div>
        @endunless
    </div>
</div>
@endif
