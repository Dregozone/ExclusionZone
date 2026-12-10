{{-- PDA Skill Tracker tab, loaded when the survivor first opens it (see PdaTabController). --}}
<div class="p-4">
    <div class="mb-3 flex items-baseline justify-between gap-3">
        <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Skill Tracker</p>
        <p class="font-mono text-[10px] uppercase tracking-wider text-zinc-500" data-test="skills-total-level">
            Total LV <span class="text-sm font-semibold text-emerald-400">{{ number_format($skills->sum('level')) }}</span>
        </p>
    </div>
    <ul class="space-y-1.5">
        @foreach ($skills as $skill)
            <li class="flex items-center gap-3 rounded-md border border-zinc-800/80 bg-zinc-900/40 p-2 transition-colors hover:border-emerald-500/40 hover:bg-zinc-900/70" data-test="skill-row-{{ $skill->skill?->key }}">
                <div class="relative h-12 w-12 shrink-0 overflow-hidden rounded-md ring-1 ring-white/10">
                    <img src="{{ asset($skill->skill?->imagePath() ?? 'images/work/default.jpg') }}" alt="" class="h-full w-full object-cover" loading="lazy" />
                    <span class="absolute inset-0 bg-linear-to-t from-black/50 to-transparent" aria-hidden="true"></span>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="min-w-0 truncate text-sm font-medium text-zinc-100" title="{{ $skill->skill?->description }}">{{ $skill->skill?->display_name }}</p>
                        <p class="shrink-0 font-mono text-[10px] uppercase tracking-wider text-zinc-500">LV <span class="text-base leading-none font-semibold text-emerald-400">{{ $skill->level }}</span></p>
                    </div>
                    <div
                        class="ez-meter mt-1.5 !h-1.5 text-emerald-400"
                        role="progressbar"
                        aria-label="{{ $skill->skill?->display_name }} progress to level {{ $skill->level + 1 }}"
                        aria-valuemin="0"
                        aria-valuemax="{{ $skill->xpForNextLevel() }}"
                        aria-valuenow="{{ $skill->xp }}"
                    >
                        <div class="ez-meter-fill" style="width: {{ $skill->progressPercent() }}%"></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between gap-2 font-mono text-[10px] tabular-nums text-zinc-500">
                        <span data-test="skill-xp"><span class="text-zinc-300">{{ number_format($skill->xp) }}</span> / {{ number_format($skill->xpForNextLevel()) }} XP</span>
                        <span class="truncate">{{ number_format($skill->xpToNextLevel()) }} to LV{{ $skill->level + 1 }}</span>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
</div>
