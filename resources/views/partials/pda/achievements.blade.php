{{-- PDA Achievements tab, loaded when the survivor first opens it (see PdaTabController): unlocked feats with their dates, locked ones with what they need, hidden ones as ???. --}}
<div class="space-y-4 p-4" data-test="pda-achievements">
    <div class="flex items-baseline justify-between gap-3">
        <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Achievements</p>
        <p class="font-mono text-[10px] uppercase tracking-wider text-zinc-500">
            <span class="text-sm font-semibold text-amber-300">{{ $achievements->whereNotNull('unlocked_at')->count() }}</span> / {{ $achievements->count() }}
        </p>
    </div>
    @foreach ($achievements->groupBy('category') as $category => $entries)
        <div class="space-y-1.5">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">{{ \App\Models\Achievement::CATEGORIES[$category] ?? Str::headline($category) }}</p>
            @foreach ($entries as $entry)
                @php($isUnlocked = $entry['unlocked_at'] !== null)
                @php($isSecret = ! $isUnlocked && $entry['is_hidden'])
                <div @class([
                    'flex items-start gap-3 rounded-md border p-2.5',
                    'border-amber-500/40 bg-amber-950/30' => $isUnlocked,
                    'border-zinc-800 bg-zinc-900/40 opacity-70' => ! $isUnlocked,
                ]) data-test="achievement-{{ $entry['key'] }}" data-unlocked="{{ $isUnlocked ? 'true' : 'false' }}">
                    <span @class(['mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full border text-[11px]', 'border-amber-400/70 text-amber-300' => $isUnlocked, 'border-zinc-700 text-zinc-600' => ! $isUnlocked]) aria-hidden="true">{{ $isUnlocked ? '★' : '·' }}</span>
                    <div class="min-w-0 flex-1">
                        <p @class(['text-sm font-medium', 'text-zinc-100' => $isUnlocked, 'text-zinc-400' => ! $isUnlocked])>{{ $isSecret ? '???' : $entry['name'] }}</p>
                        <p class="text-xs text-zinc-500">{{ $isSecret ? 'A hidden achievement. Keep exploring the Zone.' : $entry['description'] }}</p>
                        @if (! $isSecret && $entry['title'])
                            <p class="mt-0.5 font-mono text-[10px] text-amber-300/80">Title: {{ $entry['title'] }}</p>
                        @endif
                    </div>
                    @if ($isUnlocked)
                        <time class="shrink-0 font-mono text-[10px] text-zinc-500" datetime="{{ $entry['unlocked_at']->toIso8601String() }}">{{ $entry['unlocked_at']->format('d M') }}</time>
                    @endif
                </div>
            @endforeach
        </div>
    @endforeach
    <p class="text-[11px] text-zinc-600">Pick a title you've earned in <a href="{{ route('profile.edit') }}" class="underline hover:text-zinc-400">your profile settings</a> to show it beside your name on the radio and high scores.</p>
</div>
