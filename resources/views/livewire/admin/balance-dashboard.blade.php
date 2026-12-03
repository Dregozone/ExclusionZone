@php
    $report = $this->report;
    $flowMax = max(1, collect($report['daily_flow'])->flatMap(fn (array $day): array => [$day['created'], $day['destroyed']])->max());
    $created = collect($report['daily_flow'])->sum('created');
    $destroyed = collect($report['daily_flow'])->sum('destroyed');
    $actionMax = max(1, collect($report['actions'])->max('scrip_per_hour') ?? 1);
    $deathMax = max(1, collect($report['deaths'])->max('count') ?? 1);
@endphp

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="ez-label !text-amber-400">{{ __('Admin console') }}</p>
            <flux:heading size="xl" class="ez-display !text-4xl !font-normal sm:!text-5xl">{{ __('Economy balance') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Scrip flows from the ledger, and work rates from real cycles, over the last :days days.', ['days' => $report['days']]) }}</flux:text>
        </div>
        <div class="w-40">
            <flux:select wire:model.live="days" aria-label="{{ __('Period') }}">
                @foreach (\App\Livewire\Admin\BalanceDashboard::PERIODS as $period)
                    <flux:select.option :value="$period">{{ __('Last :days days', ['days' => $period]) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <div class="grid gap-px overflow-hidden rounded-sm border border-zinc-700 bg-zinc-700 sm:grid-cols-3">
        <div class="bg-ez-ground/90 p-4" data-test="balance-circulation">
            <p class="ez-label">{{ __('In circulation') }}</p>
            <p class="ez-numeral mt-2 text-4xl text-amber-200">{{ number_format($report['circulation']) }}</p>
            <p class="mt-1 text-xs text-ez-muted">{{ __('Scrip held by every survivor now') }}</p>
        </div>
        <div class="bg-ez-ground/90 p-4">
            <p class="ez-label">{{ __('Created') }}</p>
            <p class="ez-numeral mt-2 text-4xl text-emerald-300" data-test="balance-created">{{ number_format($created) }}</p>
            <p class="mt-1 text-xs text-ez-muted">{{ __('Sales, rewards and starting scrip') }}</p>
        </div>
        <div class="bg-ez-ground/90 p-4">
            <p class="ez-label">{{ __('Destroyed') }}</p>
            <p class="ez-numeral mt-2 text-4xl text-red-300" data-test="balance-destroyed">{{ number_format($destroyed) }}</p>
            <p class="mt-1 text-xs text-ez-muted">{{ __('Bazaar purchases, repairs and fees') }}</p>
        </div>
    </div>

    <div class="ez-panel p-4">
        <p class="ez-label mb-3">{{ __('Scrip created vs destroyed per day') }}</p>
        <div class="space-y-1.5">
            @foreach ($report['daily_flow'] as $day)
                <div class="grid grid-cols-[4.5rem_1fr] items-center gap-3 text-xs" wire:key="flow-{{ $day['day'] }}">
                    <span class="font-mono text-zinc-500">{{ \Illuminate\Support\Carbon::parse($day['day'])->format('d M') }}</span>
                    <div class="space-y-0.5">
                        <div class="flex items-center gap-2"><div class="h-2 rounded-sm bg-emerald-400" style="width: {{ round($day['created'] / $flowMax * 100) }}%"></div><span class="font-mono text-[10px] text-emerald-300">{{ number_format($day['created']) }}</span></div>
                        <div class="flex items-center gap-2"><div class="h-2 rounded-sm bg-red-400" style="width: {{ round($day['destroyed'] / $flowMax * 100) }}%"></div><span class="font-mono text-[10px] text-red-300">{{ number_format($day['destroyed']) }}</span></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="ez-panel overflow-hidden">
            <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('By source') }}</p>
            <flux:table>
                <flux:table.rows>
                    @forelse ($report['by_source'] as $source)
                        <flux:table.row :key="'source-'.$source['label']">
                            <flux:table.cell>{{ $source['label'] }}</flux:table.cell>
                            <flux:table.cell align="end"><span @class(['font-mono tabular-nums', 'text-emerald-300' => $source['amount'] >= 0, 'text-red-300' => $source['amount'] < 0])>{{ number_format($source['amount']) }}</span></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell>{{ __('No scrip has moved yet.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="ez-panel overflow-hidden">
            <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('Top earners') }}</p>
            <flux:table>
                <flux:table.rows>
                    @forelse ($report['top_earners'] as $earner)
                        <flux:table.row :key="'earner-'.$loop->index">
                            <flux:table.cell>{{ $earner['name'] }}</flux:table.cell>
                            <flux:table.cell align="end"><span class="font-mono tabular-nums text-amber-200">{{ number_format($earner['earned']) }}</span></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell>{{ __('Nobody has earned scrip in this period.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>

    <div class="ez-panel overflow-hidden" data-test="balance-actions">
        <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('What city actions really pay') }}</p>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Action') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Cycles') }}</flux:table.column>
                <flux:table.column align="end">{{ __('XP / hour') }}</flux:table.column>
                <flux:table.column>{{ __('Scrip / hour (bazaar value)') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($report['actions'] as $action)
                    <flux:table.row :key="'action-'.$loop->index">
                        <flux:table.cell><span class="font-medium">{{ $action['label'] }}</span> <span class="text-xs text-zinc-500">{{ $action['city'] }}</span></flux:table.cell>
                        <flux:table.cell align="end"><span class="font-mono tabular-nums">{{ number_format($action['cycles']) }}</span></flux:table.cell>
                        <flux:table.cell align="end"><span class="font-mono tabular-nums">{{ number_format($action['xp_per_hour']) }}</span></flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-2"><div class="h-2 rounded-sm bg-amber-400" style="width: {{ round($action['scrip_per_hour'] / $actionMax * 120) }}px"></div><span class="font-mono text-xs tabular-nums">{{ number_format($action['scrip_per_hour']) }}</span></div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell>{{ __('No work cycles finished in this period.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="ez-panel p-4" data-test="balance-deaths">
            <p class="ez-label mb-3">{{ __('Deaths by cause') }}</p>
            @forelse ($report['deaths'] as $death)
                <div class="grid grid-cols-[6rem_1fr] items-center gap-3 py-0.5 text-xs">
                    <span class="text-zinc-300">{{ $death['cause'] }}</span>
                    <div class="flex items-center gap-2"><div class="h-2 rounded-sm bg-red-400" style="width: {{ round($death['count'] / $deathMax * 100) }}%"></div><span class="font-mono">{{ $death['count'] }}</span></div>
                </div>
            @empty
                <p class="text-xs text-zinc-500">{{ __('No deaths in this period.') }}</p>
            @endforelse
        </div>

        <div class="ez-panel overflow-hidden" data-test="balance-routes">
            <p class="ez-label border-b border-zinc-700 px-4 py-3">{{ __('Most travelled routes') }}</p>
            <flux:table>
                <flux:table.rows>
                    @forelse ($report['routes'] as $route)
                        <flux:table.row :key="'route-'.$loop->index">
                            <flux:table.cell>{{ $route['from'] }} → {{ $route['to'] }}</flux:table.cell>
                            <flux:table.cell align="end"><span class="font-mono tabular-nums">{{ number_format($route['count']) }}</span></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell>{{ __('No travel in this period.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>
</section>
