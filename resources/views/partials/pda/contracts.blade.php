{{-- PDA Jobs and daily contracts tab, loaded when the survivor first opens it (see PdaTabController). --}}
<div class="space-y-4 p-4">
    {{-- Daily contracts --}}
    @if ($dailyContracts->isNotEmpty())
        <div class="space-y-2" data-test="daily-contracts">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Daily contracts</p>
                <p class="font-mono text-[10px] uppercase tracking-wide {{ $contractStreak > 0 ? 'text-amber-400' : 'text-zinc-600' }}" data-test="contract-streak">
                    Streak {{ $contractStreak }} {{ Str::plural('day', $contractStreak) }}
                </p>
            </div>
            @foreach ($dailyContracts as $contract)
                <div @class([
                    'rounded-lg border p-3',
                    'border-emerald-700/50 bg-emerald-900/25' => $contract->isComplete(),
                    'border-zinc-800 bg-zinc-900/50' => ! $contract->isComplete(),
                ]) data-test="daily-contract-{{ $contract->difficulty }}">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm text-zinc-200">{{ $contract->objective() }}</p>
                        <span class="shrink-0 rounded-full border border-zinc-700 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide {{ $contract->isComplete() ? 'text-emerald-400' : 'text-zinc-400' }}">
                            {{ $contract->isComplete() ? 'Done' : Str::headline($contract->difficulty) }}
                        </span>
                    </div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $contract->target }}" aria-valuenow="{{ $contract->progress }}" aria-label="{{ $contract->objective() }}">
                        <div class="h-full rounded-full {{ $contract->isComplete() ? 'bg-emerald-400' : 'bg-sky-400' }}" style="width: {{ $contract->progressPercent() }}%"></div>
                    </div>
                    <p class="mt-1.5 flex justify-between font-mono text-[10px] text-zinc-500">
                        <span>{{ number_format($contract->progress) }} / {{ number_format($contract->target) }}</span>
                        <span>+{{ $contract->reward_scrip }} scrip · +{{ $contract->reward_xp }} {{ $contract->skill?->display_name }} XP</span>
                    </p>
                </div>
            @endforeach
            <p class="font-mono text-[10px] text-zinc-600">New contracts at midnight (UK time). Finish all three for a streak bonus: +{{ config('contracts.streak_bonus_scrip_per_day') }} scrip per streak day, up to {{ config('contracts.streak_cap_days') }}.</p>
        </div>
    @endif

    <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Jobs</p>

    {{-- Active quests --}}
    @if (count($jobs['active']) > 0)
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-emerald-600/70">Active</p>
            @foreach ($jobs['active'] as $entry)
                @php
                    $isRepeatable = $entry['quest']->is_repeatable;
                    $isStory = $entry['quest']->quest_type === 'story';
                    $stepCount = $entry['quest']->steps->count();
                @endphp
                <div class="rounded-lg border border-emerald-800/40 bg-emerald-900/20 p-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-medium text-zinc-200">{{ $entry['quest']->name }}</p>
                        <div class="flex shrink-0 items-center gap-1">
                            @if ($isStory)
                                <span class="rounded-full border border-amber-700/50 bg-amber-900/40 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-amber-400">Story</span>
                            @elseif ($isRepeatable)
                                <span class="rounded-full border border-sky-700/50 bg-sky-900/40 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-sky-400">Run #{{ $entry['userQuest']->completion_count + 1 }}</span>
                            @endif
                            <span class="rounded-full border border-emerald-700/50 bg-emerald-900/60 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-emerald-400">Active</span>
                        </div>
                    </div>
                    @if ($entry['current_step'] !== null)
                        <p class="mt-1.5 text-xs text-zinc-500">
                            @if ($stepCount > 2)
                                <span class="font-mono text-[10px] text-zinc-600">Step {{ $entry['userQuest']->current_step_index + 1 }}/{{ $stepCount }} ·</span>
                            @endif
                            Objective: <span class="text-zinc-400">{{ $entry['current_step']->action_label }}</span>@if ($entry['current_step']->city) in <span class="text-zinc-400">{{ $entry['current_step']->city->city }}</span>@endif
                        </p>
                        @if ($entry['action_progress'] !== null)
                            <p class="mt-1 text-xs text-zinc-600">
                                Task: <span class="text-sky-400/80">{{ $entry['action_progress']['action']?->label }} {{ $entry['action_progress']['progress'] }}/{{ $entry['action_progress']['count'] }}</span>
                            </p>
                        @endif
                        @if (count($entry['requirements']) > 0)
                            <p class="mt-1 text-xs text-zinc-600">
                                Requires: <span class="text-amber-500/80">{{ collect($entry['requirements'])->map(fn ($requirement) => $requirement['item']?->name.' ×'.$requirement['quantity'])->implode(', ') }}</span>
                            </p>
                        @endif
                    @endif
                    @if (count($entry['userQuest']->notes ?? []) > 0)
                        <div class="mt-2 space-y-1 border-t border-zinc-800 pt-2">
                            @foreach ($entry['userQuest']->notes as $note)
                                <p class="font-mono text-[10px] italic leading-relaxed text-zinc-500">"{{ $note }}"</p>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Available quests --}}
    @if (count($jobs['available']) > 0)
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-600">Available</p>
            @foreach ($jobs['available'] as $item)
                @php $quest = $item['quest']; @endphp
                <div class="rounded-lg border border-zinc-800 bg-zinc-900/50 p-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-medium text-zinc-300">{{ $quest->name }}</p>
                        <div class="flex shrink-0 items-center gap-1">
                            @if ($item['type'] === 'story')
                                <span class="rounded-full border border-amber-700/50 bg-amber-900/40 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-amber-500">Story</span>
                            @elseif ($item['type'] === 'repeatable_job')
                                <span class="rounded-full border border-sky-700/50 bg-sky-900/40 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-sky-400">Run #{{ $item['completion_count'] + 1 }}</span>
                            @endif
                        </div>
                    </div>
                    <p class="mt-0.5 text-xs text-zinc-600">{{ $quest->description }}</p>
                    @if ($quest->rewardSkill || $quest->rewardItem)
                        <p class="mt-1.5 text-xs text-zinc-700">
                            Reward:
                            @if ($quest->rewardSkill && $quest->reward_xp_amount)
                                <span class="text-emerald-600/70">+{{ number_format($quest->reward_xp_amount) }} {{ $quest->rewardSkill->display_name }} XP</span>
                            @endif
                            @if ($quest->rewardItem)
                                <span class="text-emerald-600/70">+{{ $quest->reward_item_quantity }}× {{ $quest->rewardItem->name }}</span>
                            @endif
                        </p>
                    @endif
                    <form method="POST" action="{{ route('quest.accept', $quest) }}" class="mt-2">
                        @csrf
                        <flux:button type="submit" variant="primary" size="sm" class="w-full">
                            @if ($item['type'] === 'story')
                                Start quest
                            @elseif ($item['type'] === 'repeatable_job')
                                Start run #{{ $item['completion_count'] + 1 }}
                            @else
                                Accept job
                            @endif
                        </flux:button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Completed quests --}}
    @if (count($jobs['completed']) > 0)
        <div class="space-y-2">
            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">Completed</p>
            @foreach ($jobs['completed'] as $userQuest)
                <div class="rounded-lg border border-zinc-800/50 bg-zinc-900/30 px-3 py-2 opacity-60">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-medium text-zinc-400">{{ $userQuest->quest->name }}</p>
                        <div class="flex items-center gap-1">
                            @if ($userQuest->quest->quest_type === 'story')
                                <span class="shrink-0 rounded-full bg-amber-900/30 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-amber-700">Story</span>
                            @endif
                            <span class="shrink-0 rounded-full bg-zinc-800 px-1.5 py-0.5 font-mono text-[9px] uppercase tracking-wide text-zinc-500">Done</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Empty state --}}
    @if (count($jobs['active']) === 0 && count($jobs['available']) === 0 && count($jobs['completed']) === 0)
        <div class="flex flex-col items-center justify-center py-10 text-center">
            <p class="font-mono text-xs text-zinc-600">No jobs available right now.</p>
        </div>
    @endif
</div>
