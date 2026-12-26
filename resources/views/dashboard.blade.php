<x-layouts::app :title="__('City Menu')">
    @php
        $healthTone = fn (array $state): string => match (true) {
            $state['timer_increase_percent'] >= 50 => 'danger',
            $state['timer_increase_percent'] > 0 => 'warn',
            default => 'ok',
        };
        $needTone = fn (array $state): string => match (true) {
            $state['value'] >= $state['maximum'] => 'danger',
            $state['timer_increase_percent'] > 0 => 'warn',
            default => 'ok',
        };
        $coordinates = $city && $city->lat !== null && $city->lng !== null
            ? sprintf('%.4f° %s · %.4f° %s', abs($city->lat), $city->lat >= 0 ? 'N' : 'S', abs($city->lng), $city->lng >= 0 ? 'E' : 'W')
            : null;
    @endphp

    <div class="flex h-full w-full flex-1 flex-col gap-6 pb-28">
        @if (session('status'))
            <x-session-toast :toast="['text' => session('status')]" />
        @endif

        {{-- First day: one step at a time, never a lock --}}
        @if ($first_day)
            <div class="ez-panel flex flex-wrap items-center gap-x-5 gap-y-3 border-amber-400/50 px-4 py-3" data-test="first-day">
                <div class="flex items-center gap-2">
                    <flux:icon.signal variant="micro" class="text-amber-300" />
                    <p class="ez-label !text-amber-300">First day · step {{ $first_day['number'] }} of {{ $first_day['total'] }}</p>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-ez-ink" data-test="first-day-step">{{ $first_day['label'] }}</p>
                    <p class="text-sm text-ez-muted">{{ $first_day['hint'] }}</p>
                </div>
                <div class="ez-meter w-28 text-amber-300" aria-hidden="true"><div class="ez-meter-fill" style="width: {{ (int) round(($first_day['number'] - 1) / max(1, $first_day['total']) * 100) }}%"></div></div>
                <form method="POST" action="{{ route('first-day.skip') }}">
                    @csrf
                    <flux:button type="submit" size="sm" variant="ghost" data-test="first-day-skip">Skip the guide</flux:button>
                </form>
            </div>
        @endif

        {{-- Survivor HUD: always-visible condition strip --}}
        <div class="ez-panel sticky top-2 z-10 px-4 py-3" data-work-live="hud" data-test="survivor-hud">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                <div class="flex min-w-0 items-center gap-2.5">
                    <span class="relative flex size-2.5 shrink-0 text-emerald-400" aria-hidden="true">
                        <span class="ez-ping absolute inset-0 rounded-full"></span>
                        <span class="relative size-2.5 rounded-full bg-current"></span>
                    </span>
                    <p class="truncate text-sm">
                        <span class="font-medium text-ez-ink"><x-survivor-name :user="$player" /></span>
                        <span class="text-ez-muted">in</span>
                        <span class="ez-display text-lg text-ez-ink">{{ $city?->city }}</span>
                    </p>
                    @if ($outfit = $player->equippedCosmetic('outfitSkin'))
                        <span class="ez-outfit ez-outfit-{{ $outfit->styleKey() }} inline-flex shrink-0 items-center gap-1 rounded-sm border px-2 py-0.5 font-mono text-[10px] uppercase tracking-wider" data-test="outfit-badge" title="Outfit: {{ $outfit->name }}">
                            <flux:icon.sparkles variant="micro" />
                            {{ $outfit->name }}
                        </span>
                    @endif
                </div>

                <div class="grid basis-full grid-cols-3 gap-2 sm:basis-auto sm:flex-1 sm:gap-4 sm:min-w-[22rem]">
                    @foreach (['health' => __('Health'), 'hunger' => __('Hunger'), 'fatigue' => __('Fatigue')] as $need => $needLabel)
                        @php($state = $condition[$need])
                        <x-zone.meter
                            compact
                            :label="$needLabel"
                            :value="$state['value']"
                            :maximum="$state['maximum']"
                            :tone="$need === 'health' ? $healthTone($state) : $needTone($state)"
                            :reading="$state['value']"
                            :status="$state['label']"
                            data-test="condition-{{ $need }}"
                        />
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <x-zone.scrip :amount="$scrip" class="rounded-sm border border-amber-400/40 px-2 py-1 text-[11px] text-amber-200" data-test="hud-scrip" />
                    <span @class([
                        'rounded-sm border px-2 py-1 font-mono text-[11px] whitespace-nowrap',
                        'border-zinc-700 text-ez-muted' => $condition['timer_increase_percent'] === 0,
                        'border-amber-400/60 text-amber-400' => $condition['timer_increase_percent'] > 0,
                    ]) data-test="condition-timer-penalty">
                        {{ $condition['timer_increase_percent'] === 0 ? 'No drag on timers' : "▲ Timers +{$condition['timer_increase_percent']}%" }}
                    </span>
                    @if ($active_work && ! $active_work['is_retreat'])
                        <form method="POST" action="{{ route('work.cancel') }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-8 items-center gap-1.5 rounded-sm border border-red-400/70 bg-red-500/15 px-2.5 py-1 font-mono text-[11px] font-semibold tracking-wide text-red-200 uppercase transition hover:bg-red-500/30" data-test="hud-stop-work">
                                <span class="size-2 rounded-[1px] bg-current" aria-hidden="true"></span>
                                {{ $active_work['type'] === 'city_action' ? 'Stop work' : 'Cancel' }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            <span class="hidden" data-pda-alerts='@json($alerts)'></span>
        </div>

        @if ($recovery)
            {{-- Recovery after death: work and travel stay locked until the countdown ends --}}
            <div
                x-data="{
                    deadline: Date.parse(@js($recovery['until_iso'])),
                    remaining: {{ $recovery['remaining_seconds'] }},
                    timerId: null,
                    init() {
                        this.tick();
                        this.timerId = window.setInterval(() => this.tick(), 1000);
                    },
                    destroy() {
                        window.clearInterval(this.timerId);
                    },
                    tick() {
                        this.remaining = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));

                        if (this.remaining === 0) {
                            window.clearInterval(this.timerId);
                            window.location.reload();
                        }
                    },
                    formatted() {
                        const minutes = Math.floor(this.remaining / 60);

                        return `${minutes}:${String(this.remaining % 60).padStart(2, '0')}`;
                    },
                }"
                class="ez-panel flex flex-wrap items-center gap-4 !border-red-400/50 px-4 py-3"
                role="status"
                data-test="recovery-countdown"
            >
                <span class="ez-numeral text-4xl text-red-300 tabular-nums" x-text="formatted()">{{ gmdate('i:s', $recovery['remaining_seconds']) }}</span>
                <div class="min-w-0 flex-1">
                    <p class="ez-label !text-red-300">Recovering after your collapse</p>
                    <p class="mt-1 text-sm text-ez-muted">You can't work or travel until the countdown ends ({{ $recovery['until_human'] }}). You can still eat, patch yourself up, trade and sort your gear.</p>
                </div>
            </div>
        @endif

        @if ($death_report)
            {{-- Journal page: what happened, in your own notebook --}}
            <div class="ez-paper mx-auto mt-3 w-full max-w-3xl -rotate-[0.4deg] p-6 sm:p-8" role="alert" data-test="death-report">
                <span class="ez-stamp absolute top-5 right-5 text-xs sm:text-sm" aria-hidden="true">Pulled back</span>
                <p class="font-mono text-xs font-semibold uppercase tracking-[0.25em] text-ez-stamp">You died</p>
                <h2 class="ez-display mt-3 max-w-[18ch] text-4xl text-ez-paper-ink sm:text-5xl">Someone pulled you back</h2>
                <p class="mt-4 max-w-2xl font-serif text-[15px] leading-6 text-ez-paper-ink">{{ $death_report }}</p>
                <form method="POST" action="{{ route('death-report.dismiss') }}" class="mt-6">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-sm bg-ez-paper-ink px-5 py-2.5 font-mono text-sm text-ez-paper transition hover:bg-black" data-test="dismiss-death-report">I'll be more careful</button>
                </form>
            </div>
        @endif

        @if ($trouble)
            {{-- Encounter takeover: hazard bar, heat bloom, three choices --}}
            <section class="ez-panel overflow-hidden !border-red-500/50" role="alert" data-test="trouble-panel">
                <div class="ez-hazard h-2" aria-hidden="true"></div>
                <div class="relative p-5 sm:p-7">
                    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_80%_0%,rgb(255_107_74/0.22),transparent_55%)]" aria-hidden="true"></div>
                    <div class="relative">
                        <p class="flex items-center gap-2 font-mono text-xs font-semibold uppercase tracking-[0.22em] text-red-400">
                            <flux:icon.exclamation-triangle variant="micro" />
                            Trouble at the edge of {{ $city?->city }}
                        </p>
                        <h2 class="ez-display mt-3 max-w-[20ch] text-4xl text-ez-ink sm:text-6xl">{{ $trouble['name'] }} block the way in</h2>
                        <p class="mt-4 max-w-3xl text-sm leading-6 text-ez-muted">{{ $trouble['description'] }} Nothing else can be done here until you deal with them.</p>
                        @if ($trouble['route_stops'] !== [])
                            <p class="mt-2 text-sm text-ez-muted" data-test="trouble-route">
                                Get past them and your route carries on to {{ implode(' → ', $trouble['route_stops']) }}.
                            </p>
                        @endif
                    </div>

                    <div class="relative mt-6 grid gap-4 lg:grid-cols-3">
                        <div class="ez-card ez-heat flex min-w-0 flex-col p-4">
                            <h3 class="ez-display text-2xl text-ez-ink">Attack</h3>
                            <p class="mt-1 font-numeral text-5xl font-light text-ez-ink tabular-nums" aria-hidden="true">{{ $trouble['win_chance_percent'] }}<span class="ml-1 font-mono text-xs tracking-widest text-ez-muted">% TO WIN</span></p>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-800" aria-hidden="true">
                                <div class="h-full bg-linear-to-r from-red-500 via-amber-400 to-emerald-400" style="width: {{ $trouble['win_chance_percent'] }}%"></div>
                            </div>
                            <p class="mt-3 flex-1 text-sm text-ez-muted">
                                Tests your {{ $trouble['skill_name'] }} against fighters of level {{ $trouble['fighter_level'] }}.
                                You take {{ $trouble['damage_min'] }}–{{ $trouble['damage_max'] }} damage if you lose, and {{ config('trouble.fight.damage_taken_on_win_percent') }}% of that if you win. Winning clears the way and pays XP and loot.
                            </p>
                            <p class="mt-3 text-sm font-medium text-ez-ink" data-test="trouble-win-chance">{{ $trouble['win_chance_percent'] }}% chance to win</p>
                            <form method="POST" action="{{ route('trouble.attack') }}" class="mt-3">
                                @csrf
                                <flux:button type="submit" variant="danger" class="w-full" :disabled="! $trouble['can_attack']" data-test="trouble-attack">Attack</flux:button>
                            </form>
                        </div>

                        <div
                            x-data="{ quantities: {}, demand: @js($trouble['demand_value']), values: @js(collect($trouble['barter_goods'])->mapWithKeys(fn ($goods) => [$goods['item_id'] => $goods['value']])), get offered() { return Object.entries(this.quantities).reduce((total, [itemId, quantity]) => total + (this.values[itemId] ?? 0) * Math.max(0, Number(quantity) || 0), 0); } }"
                            class="ez-card flex min-w-0 flex-col p-4"
                        >
                            <h3 class="ez-display text-2xl text-ez-ink">Buy your way in</h3>
                            <p class="mt-2 text-sm text-ez-muted">
                                They want goods worth {{ $trouble['demand_value'] }}. Each item is worth its rarity: Common 1, Uncommon 2, Rare 3, Epic 4, Scorched 5.
                            </p>
                            @if ($trouble['can_buy_in'])
                                <form method="POST" action="{{ route('trouble.buy-in') }}" class="mt-3 flex flex-1 flex-col gap-3">
                                    @csrf
                                    <div class="max-h-56 space-y-1.5 overflow-y-auto pr-1">
                                        @foreach ($trouble['barter_goods'] as $goods)
                                            <label class="flex items-center justify-between gap-3 border-b border-dashed border-zinc-700 pb-1.5 text-sm">
                                                <span class="min-w-0 truncate text-ez-ink">{{ $goods['name'] }} <span class="text-ez-muted">· {{ $goods['rarity'] }} · ×{{ $goods['owned'] }}</span></span>
                                                <input type="number" name="items[{{ $goods['item_id'] }}]" min="0" max="{{ $goods['owned'] }}" value="0" x-model="quantities[{{ $goods['item_id'] }}]" class="w-16 shrink-0 rounded-sm border border-zinc-600 bg-zinc-950 px-2 py-1 text-right font-mono text-sm text-ez-ink" data-test="trouble-offer-{{ $goods['item_id'] }}">
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="font-mono text-sm text-ez-muted">Offer worth <span class="font-semibold text-ez-ink" x-text="offered">0</span> of {{ $trouble['demand_value'] }}</p>
                                    <flux:button type="submit" variant="primary" class="w-full" x-bind:disabled="offered < demand" data-test="trouble-buy-in">Hand it over</flux:button>
                                </form>
                            @else
                                <p class="mt-3 rounded-sm border border-dashed border-zinc-600 p-3 text-sm text-ez-muted" data-test="trouble-cannot-buy-in">
                                    You don't carry enough to pay them off.
                                </p>
                            @endif
                        </div>

                        <div class="ez-card flex min-w-0 flex-col p-4">
                            <h3 class="ez-display text-2xl text-ez-ink">Run away</h3>
                            <p class="mt-2 flex-1 text-sm text-ez-muted">
                                @if ($trouble['origin_city'])
                                    Head back to {{ $trouble['origin_city'] }} on the usual travel timer. Once you run, you cannot turn back, and the rest of your route is dropped.
                                @else
                                    There is nowhere to run back to.
                                @endif
                            </p>
                            <form method="POST" action="{{ route('trouble.run') }}" class="mt-3">
                                @csrf
                                <flux:button type="submit" variant="ghost" class="w-full" :disabled="! $trouble['can_run']" data-test="trouble-run">Run back</flux:button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        @if ($last_work_report)
            <div class="ez-panel flex items-start gap-3 px-4 py-3" data-test="last-work-report">
                <span class="ez-label shrink-0 pt-0.5 !text-amber-400">Report</span>
                <p class="ez-phosphor text-sm">{{ $last_work_report }}</p>
            </div>
        @endif

        @if ($active_work)
            <div
                @if ($active_work['type'] === 'city_action') data-work-loop data-available-at="{{ $active_work['available_at_iso'] }}" @endif
                x-data="{
                    remainingSeconds: {{ $active_work['remaining_seconds'] }},
                    totalSeconds: {{ max(1, (int) ($active_work['duration_seconds'] ?? $active_work['remaining_seconds'])) }},
                    deadline: Date.parse(@js($active_work['available_at_iso'])),
                    timerId: null,
                    isLoop: @js($active_work['type'] === 'city_action'),
                    isTravel: @js($active_work['type'] === 'travel'),
                    nextRefreshAt: 0,
                    isOnScreen: true,
                    observer: null,
                    init() {
                        this.tick();
                        this.timerId = window.setInterval(() => this.tick(), 1000);

                        {{-- Only repaint the countdown while it can be seen; settling cycles still happens off screen. --}}
                        if ('IntersectionObserver' in window) {
                            this.observer = new IntersectionObserver(([entry]) => {
                                this.isOnScreen = entry.isIntersecting;
                            });
                            this.observer.observe(this.$el);
                        }
                    },
                    destroy() {
                        window.clearInterval(this.timerId);
                        this.observer?.disconnect();
                    },
                    tick() {
                        const remaining = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));

                        if ((this.isOnScreen && ! document.hidden) || remaining === 0) {
                            this.remainingSeconds = remaining;
                        }

                        if (this.isLoop && remaining === 0 && Date.now() >= this.nextRefreshAt) {
                            this.nextRefreshAt = Date.now() + 5000;
                            this.refreshLoop();
                        }

                        if (this.isTravel && remaining === 0 && Date.now() >= this.nextRefreshAt) {
                            this.nextRefreshAt = Date.now() + 5000;
                            window.location.reload();
                        }
                    },
                    async refreshLoop() {
                        {{-- Offline for a moment: tick() tries again shortly, and the server keeps settling meanwhile. --}}
                        const page = await window.ezRefreshLive?.();

                        if (! page) {
                            return;
                        }

                        const loop = page.querySelector('[data-work-loop]');

                        if (loop === null) {
                            window.location.reload();

                            return;
                        }

                        this.deadline = Date.parse(loop.dataset.availableAt);
                        this.tick();
                    },
                    formattedRemaining() {
                        const minutes = Math.floor(this.remainingSeconds / 60);
                        const seconds = String(this.remainingSeconds % 60).padStart(2, '0');

                        return `${minutes}:${seconds}`;
                    },
                    ringOffset() {
                        return 276.46 * Math.min(1, this.remainingSeconds / this.totalSeconds);
                    }
                }"
                x-init="init()"
                class="ez-panel overflow-hidden !border-amber-400/40"
            >
                <div class="grid gap-0 xl:grid-cols-[0.9fr_1.1fr]">
                    <div class="relative min-h-56">
                        <img
                            src="{{ $active_work['image_url'] }}"
                            alt=""
                            class="absolute inset-0 h-full w-full object-cover opacity-60"
                            data-test="active-work-image"
                        >
                        <div class="absolute inset-0 bg-linear-to-t from-ez-ground via-ez-ground/40 to-transparent xl:bg-linear-to-r" aria-hidden="true"></div>
                        <div class="relative flex h-full flex-col items-center justify-center gap-2 p-6">
                            <div class="relative size-44">
                                <svg viewBox="0 0 100 100" class="size-full -rotate-90" aria-hidden="true">
                                    <circle cx="50" cy="50" r="44" fill="none" stroke="currentColor" class="text-zinc-700" stroke-width="5" />
                                    <circle cx="50" cy="50" r="44" fill="none" stroke="currentColor" class="text-amber-400" stroke-width="5" stroke-linecap="round" stroke-dasharray="276.46" x-bind:stroke-dashoffset="ringOffset()" />
                                </svg>
                                <div class="absolute inset-0 grid place-content-center text-center">
                                    <p class="ez-numeral text-5xl text-ez-ink" x-text="formattedRemaining()" role="timer" aria-live="off"></p>
                                    <p class="ez-label mt-1">Remaining</p>
                                </div>
                            </div>
                            <p class="max-w-xs text-center text-xs text-ez-muted">
                                @if ($active_work['type'] === 'city_action')
                                    Until the next payout. Repeats automatically.
                                @elseif ($active_work['type'] === 'travel')
                                    Until you reach {{ $active_work['to_city'] }}. You arrive automatically.
                                @else
                                    Server unlocks completion {{ $active_work['available_at_human'] }}.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="space-y-4 p-5 sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="min-w-0 flex-1 basis-64">
                                <p class="ez-label !text-amber-400">Active timer</p>
                                <h2 class="ez-display mt-2 text-4xl text-ez-ink">{{ $active_work['title'] }}</h2>
                                <p class="mt-2 max-w-2xl text-sm text-ez-muted">{{ $active_work['description'] }}</p>
                            </div>

                            @unless ($active_work['is_retreat'])
                                <form method="POST" action="{{ route('work.cancel') }}" class="w-full shrink-0 sm:w-auto">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center gap-2.5 rounded-sm border border-red-300/80 bg-red-600 px-5 py-3 font-mono text-sm font-semibold tracking-wider text-white uppercase shadow-[0_0_18px_rgba(239,68,68,0.35)] transition hover:bg-red-500 focus-visible:ring-2 focus-visible:ring-red-300 sm:w-auto" data-test="cancel-work">
                                        <span class="size-3 rounded-[2px] bg-current" aria-hidden="true"></span>
                                        {{ match ($active_work['type']) {
                                            'city_action' => 'Stop working',
                                            'travel' => 'Cancel route',
                                            default => 'Take offering back',
                                        } }}
                                    </button>
                                </form>
                            @endunless
                        </div>

                        @if ($active_work['type'] === 'city_action')
                            <div class="rounded-sm border border-zinc-700 bg-zinc-950/60 p-4 text-sm" data-work-live="loop-progress" data-test="work-loop-progress">
                                <p class="ez-phosphor">
                                    &gt; {{ $active_work['cycles_completed'] }} {{ Str::plural('cycle', $active_work['cycles_completed']) }} completed
                                    · +{{ $active_work['xp_earned'] }} XP so far. Keeps running if you leave, and stops {{ $active_work['loop_ends_at_human'] }}.
                                </p>
                                @if ($active_work['last_cycle_summary'])
                                    <p class="ez-phosphor mt-2 opacity-80">&gt; Last cycle: {{ $active_work['last_cycle_summary'] }}</p>
                                @endif
                            </div>
                        @endif

                        @if ($active_work['enemy'])
                            @php($enemy = $active_work['enemy'])
                            <div class="ez-card ez-heat p-4 text-sm text-ez-muted" data-work-live="enemy" data-test="work-enemy">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <p class="font-medium text-red-300">{{ ($enemy['is_boss'] ?? false) ? 'Boss contract' : 'Fighting' }}: {{ $enemy['name'] }}</p>
                                    <p class="font-mono text-xs">{{ $enemy['health'] }} / {{ $enemy['maximum'] }} health</p>
                                </div>
                                <div class="ez-meter mt-2" aria-hidden="true">
                                    <div class="ez-meter-fill text-red-400" style="width: {{ (int) round($enemy['health'] / max(1, $enemy['maximum']) * 100) }}%"></div>
                                </div>
                                <p class="mt-2">{{ $enemy['description'] }} One round is fought each cycle. You break off and flee if your health drops to {{ config('combat.flee_at_health') }}.</p>
                                <x-fight-odds :enemy="$enemy" :show-name="false" class="mt-3" data-test="work-enemy-odds" />
                            </div>
                        @endif

                        @if ($active_work['weather']->isBad())
                            <div class="rounded-sm border border-sky-400/40 bg-sky-500/10 p-4 text-sm text-ez-muted" data-test="active-work-weather">
                                <span class="font-medium text-sky-300">{{ $active_work['weather']->label() }}:</span>
                                {{ match ($active_work['type']) {
                                    'travel' => "This route takes {$active_work['weather']->timerIncreasePercent()}% longer in the {$active_work['weather']->value}.",
                                    'brain_scorcher' => "The Brain Scorcher runs {$active_work['weather']->timerIncreasePercent()}% slower in the {$active_work['weather']->value}.",
                                    'lesson' => "This lesson takes {$active_work['weather']->timerIncreasePercent()}% longer in the {$active_work['weather']->value}.",
                                    default => $active_work['weather']->effectsSummary(),
                                } }}
                            </div>
                        @endif

                        @if ($active_work['skill_name'])
                            <div class="rounded-sm border border-zinc-700 p-4" data-work-live="training-focus">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <p class="ez-label">Training focus</p>
                                        <p class="mt-1 text-lg font-semibold text-ez-ink">{{ $active_work['skill_name'] }}</p>
                                        <p class="mt-1 text-sm text-ez-muted">Level {{ $active_work['skill_level'] }} · {{ $active_work['skill_xp'] }} / {{ $active_work['skill_next_level_xp'] }} XP</p>
                                    </div>

                                    <div class="text-right text-sm text-ez-muted">
                                        <p>{{ $active_work['skill_xp_remaining'] }} XP to next level</p>
                                        <p class="mt-1 font-mono text-ez-ink">{{ $active_work['duration_seconds'] }}s total duration</p>
                                    </div>
                                </div>

                                <div class="ez-meter mt-3" aria-hidden="true">
                                    <div class="ez-meter-fill text-amber-400" style="width: {{ $active_work['skill_progress_percent'] }}%"></div>
                                </div>
                            </div>
                        @elseif ($active_work['type'] === 'brain_scorcher')
                            <div class="rounded-sm border border-fuchsia-400/40 bg-fuchsia-500/10 p-4 text-sm text-ez-muted">
                                <span class="font-medium text-fuchsia-300">Offering note:</span>
                                The offering burns when you complete the work. It does not grant skill experience.
                            </div>
                        @else
                            <div class="rounded-sm border border-zinc-700 p-4 text-sm text-ez-muted">
                                @if ($active_work['route_stops'] !== [])
                                    <p data-test="travel-route">
                                        <span class="font-medium text-ez-ink">Route:</span>
                                        {{ implode(' → ', [$active_work['from_city'], $active_work['to_city'], ...$active_work['route_stops']]) }}
                                    </p>
                                    <p class="mt-2">
                                        After {{ $active_work['to_city'] }} the journey carries on to {{ Arr::last($active_work['route_stops']) }} on its own.
                                    </p>
                                @endif
                                <p @class(['mt-2' => $active_work['route_stops'] !== []])>
                                    <span class="font-medium text-ez-ink">Travel note:</span>
                                    @if ($active_work['is_retreat'])
                                        This route does not grant skill experience, and there is no turning back.
                                    @else
                                        This route does not grant skill experience. Cancel before arrival if you want to stay in {{ $active_work['from_city'] }}.
                                    @endif
                                </p>
                            </div>
                        @endif

                        @if ($active_work['can_queue'])
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-zinc-700 bg-zinc-950/60 px-3 py-2.5 text-sm" data-test="work-queue">
                                @if ($active_work['queued_action'])
                                    <p class="text-ez-ink">
                                        <span class="ez-label !text-ez-signal">Up next</span>
                                        <span class="ml-2 font-medium" data-test="queued-action">{{ $active_work['queued_action']['label'] }}</span>
                                        <span class="text-ez-muted">· starts when this {{ $active_work['type'] === 'travel' ? 'route' : 'loop' }} ends, with a fresh {{ \App\Actions\Game\AdvanceWorkLoop::MAX_LOOP_HOURS }}-hour limit.</span>
                                    </p>
                                    <form method="POST" action="{{ route('work.queue.clear') }}">
                                        @csrf
                                        <flux:button type="submit" size="sm" variant="ghost" data-test="clear-queue">Clear queue</flux:button>
                                    </form>
                                @elseif ($active_work['type'] === 'travel' && $active_work['queueable_actions'] !== [])
                                    <form method="POST" action="{{ route('work.queue') }}" class="flex w-full flex-wrap items-center gap-2">
                                        @csrf
                                        <label for="queue-on-arrival" class="ez-label">Queue on arrival</label>
                                        <select id="queue-on-arrival" name="city_action_id" class="min-h-9 min-w-0 flex-1 rounded-sm border border-zinc-700 bg-zinc-950 px-2 text-sm text-ez-ink">
                                            @foreach ($active_work['queueable_actions'] as $queueable)
                                                <option value="{{ $queueable['id'] }}">{{ $queueable['label'] }}</option>
                                            @endforeach
                                        </select>
                                        <flux:button type="submit" size="sm" data-test="queue-on-arrival">Queue</flux:button>
                                    </form>
                                @else
                                    <p class="text-ez-muted">Nothing queued. Use <span class="text-ez-ink">Queue next</span> on an action below to start it when this loop ends.</p>
                                @endif
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center gap-3">
                            @if (in_array($active_work['type'], ['brain_scorcher', 'lesson'], true))
                                <form method="POST" action="{{ route('work.complete') }}">
                                    @csrf
                                    <flux:button type="submit" variant="primary" x-bind:disabled="remainingSeconds > 0">
                                        Complete work
                                    </flux:button>
                                </form>
                            @endif

                            <p class="text-xs text-ez-muted">
                                {{ match (true) {
                                    $active_work['is_retreat'] => 'Running from trouble cannot be canceled.',
                                    $active_work['type'] === 'city_action' => 'Stopping pays out finished cycles. The unfinished one earns nothing.',
                                    $active_work['type'] === 'travel' => 'Canceling keeps you in '.$active_work['from_city'].'. Arrival is always verified on the server.',
                                    default => 'Completion is always verified on the server, even if the local timer is modified.',
                                } }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="grid gap-6 xl:grid-cols-[1.1fr_0.9fr]">
            {{-- Location: the place name is the hero --}}
            <section class="flex min-w-0 flex-col gap-5 pt-2" data-test="location-hero">
                <div>
                    <p class="ez-label !text-ez-signal">{{ $coordinates ?? 'Position unknown' }} · Current location</p>
                    <h1 class="ez-display mt-2 text-[clamp(3.75rem,11vw,8.5rem)] text-ez-ink">{{ $city?->city }}</h1>
                    <p class="mt-3 text-sm text-ez-muted">{{ $country?->country }} · {{ $city?->biome }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    @if ($city?->has_trade_post)
                        <p class="inline-flex items-center gap-1.5 rounded-sm border border-emerald-400/50 px-2.5 py-1 font-mono text-[11px] text-emerald-300" data-test="trade-post-badge">
                            <flux:icon.arrows-right-left variant="micro" />
                            Trade post · open the Trade tab on your PDA
                        </p>
                    @endif
                    <p class="inline-flex items-center rounded-sm border border-zinc-700 px-2.5 py-1 font-mono text-[11px] text-ez-muted">
                        {{ Str::headline($player->role_key) }} · {{ $player->hasPremiumEntitlement() ? 'Supporter' : 'Not a supporter' }} · {{ $player->isMuted() ? 'Muted on radio' : 'Radio open' }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-px overflow-hidden rounded-sm border border-zinc-700 bg-zinc-700 md:grid-cols-4">
                    <div @class([
                        'col-span-2 p-4 md:col-span-1',
                        'bg-ez-ground/90' => ! $weather?->isBad(),
                        'bg-sky-950/90' => $weather?->isBad(),
                    ]) data-test="current-weather">
                        <p class="ez-label">Current weather</p>
                        <p @class(['mt-2 text-xl font-semibold', 'text-ez-ink' => ! $weather?->isBad(), 'text-sky-300' => $weather?->isBad()])>{{ $weather?->label() }}</p>
                        <p class="mt-1 text-xs text-ez-muted">{{ $weather?->effectsSummary() }}</p>
                    </div>
                    <div class="bg-ez-ground/90 p-4">
                        <p class="ez-label">Average temperature</p>
                        <p class="ez-numeral mt-2 text-4xl text-ez-ink">{{ $country?->avg_temp_c }}°C</p>
                    </div>
                    <div class="bg-ez-ground/90 p-4">
                        <p class="ez-label">Rain chance</p>
                        <p class="ez-numeral mt-2 text-4xl text-ez-ink">{{ $city?->rain_chance_pct }}%</p>
                    </div>
                    <div @class(['col-span-2 p-4 md:col-span-1', 'bg-ez-ground/90' => $city?->trouble_chance_pct < 50, 'bg-red-950/80' => $city?->trouble_chance_pct >= 50])>
                        <p class="ez-label">Trouble chance</p>
                        <p @class(['ez-numeral mt-2 text-4xl', 'text-ez-ink' => $city?->trouble_chance_pct < 50, 'text-red-300' => $city?->trouble_chance_pct >= 50])>{{ $city?->trouble_chance_pct }}%</p>
                    </div>
                </div>

                <x-zone.world-events :events="$world_events" :show-area="false" />

                {{-- Kill board: a boss under contract in this city, who is hurting it most, and recent kills --}}
                @if ($kill_board['contract'] || $kill_board['recent_kills']->isNotEmpty())
                    <section class="ez-card ez-heat p-4" aria-labelledby="kill-board-heading" data-test="kill-board">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 id="kill-board-heading" class="ez-label !text-red-300">Kill board · Combat contract</h2>
                            @if ($contract = $kill_board['contract'])
                                <p class="font-mono text-[11px] text-ez-muted">Open until {{ $contract->ends_at->format('D H:i') }}</p>
                            @endif
                        </div>

                        @if ($contract = $kill_board['contract'])
                            <div class="mt-3 grid gap-4 md:grid-cols-[1.2fr_1fr]">
                                <div>
                                    <p class="text-lg font-semibold text-ez-ink" data-test="kill-board-boss">{{ $contract->enemy->name }} <span class="font-mono text-xs font-normal text-ez-muted">Lv {{ $contract->enemy->level }} · {{ $contract->enemy->skill_key === 'combat_ranged' ? 'Ranged' : 'Melee' }}</span></p>
                                    <p class="mt-1 text-sm text-ez-muted">{{ $contract->enemy->description }}</p>
                                    <x-zone.meter
                                        class="mt-3"
                                        :label="__('Boss health')"
                                        :value="$contract->health"
                                        :maximum="$contract->max_health"
                                        tone="danger"
                                        data-test="kill-board-health"
                                    />
                                    <p class="mt-2 text-xs text-ez-muted">Every survivor fighting it wears down the same health. When it falls, everyone who hurt it gets XP and loot by their share of the damage, plus a roll on its rare drops.</p>
                                    @if ($kill_board['own_damage'] > 0)
                                        <p class="mt-2 text-xs text-emerald-300" data-test="kill-board-own-damage">You have dealt {{ number_format($kill_board['own_damage']) }} damage.</p>
                                    @endif
                                    <form method="POST" action="{{ route('boss-contracts.join', $contract) }}" class="mt-3">
                                        @csrf
                                        <flux:button type="submit" variant="danger" class="w-full sm:w-auto" :disabled="(bool) $active_work" data-test="kill-board-join">{{ $active_work ? 'Finish your current work to join' : 'Join the fight' }}</flux:button>
                                    </form>
                                </div>
                                <div>
                                    <h3 class="ez-label">Top damage</h3>
                                    @if ($kill_board['top']->isEmpty())
                                        <p class="mt-2 text-xs text-ez-muted">Nobody has drawn blood yet.</p>
                                    @else
                                        <ol class="mt-2 space-y-1 text-sm" data-test="kill-board-top">
                                            @foreach ($kill_board['top'] as $contribution)
                                                <li class="flex items-baseline justify-between gap-3">
                                                    <span class="min-w-0 truncate text-ez-ink"><span class="font-mono text-xs text-ez-muted">{{ $loop->iteration }}.</span> {{ $contribution->user?->name }}</span>
                                                    <span class="shrink-0 font-mono text-xs text-ez-muted">{{ number_format($contribution->damage) }}</span>
                                                </li>
                                            @endforeach
                                        </ol>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($kill_board['recent_kills']->isNotEmpty())
                            <div class="mt-4 border-t border-zinc-800 pt-3">
                                <h3 class="ez-label">Recent kills</h3>
                                <ul class="mt-2 space-y-1 text-xs text-ez-muted" data-test="kill-board-recent">
                                    @foreach ($kill_board['recent_kills'] as $kill)
                                        <li>{{ $kill->enemy?->name }} fell {{ $kill->defeated_at->diffForHumans() }}@if ($top = $kill->contributions->first()), most damage by {{ $top->user?->name }} ({{ number_format($top->damage) }})@endif.</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endif

                @if ($supply_drop)
                    <form method="POST" action="{{ route('world-events.search-supply-drop', $supply_drop['event']) }}" class="ez-card flex flex-wrap items-center justify-between gap-3 border-amber-400/50 p-4" data-test="supply-drop">
                        @csrf
                        <div class="min-w-0">
                            <p class="ez-label !text-amber-300">Special action · Supply drop</p>
                            <p class="mt-1 text-sm text-ez-muted">Search the crate once before it's gone. It takes no time.</p>
                        </div>
                        <flux:button type="submit" variant="primary" :disabled="! $supply_drop['available']" data-test="search-supply-drop">Search the crate</flux:button>
                    </form>
                @endif

                <div class="ez-panel ez-scanlines flex items-start gap-3 px-4 py-3">
                    <span class="ez-label shrink-0 pt-0.5 !text-ez-phosphor">Intercept</span>
                    <p class="ez-phosphor text-sm"><span class="font-semibold">Scout report:</span> {{ $local_event }}</p>
                </div>

                {{-- Who's here: survivors in this city active in the last few minutes --}}
                <div class="ez-panel px-4 py-3" data-test="whos-here">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="ez-label">Who's here</p>
                        <p class="font-mono text-[10px] text-zinc-500">Active in the last {{ config('radio.whos_here_minutes') }} min</p>
                    </div>
                    @if ($survivors_here->isEmpty())
                        <p class="mt-2 text-xs text-ez-muted" data-test="whos-here-empty">No other survivors around right now. Try the local channel on your PDA radio.</p>
                    @else
                        <ul class="mt-2 flex flex-wrap gap-2" role="list">
                            @foreach ($survivors_here as $survivor)
                                <li class="flex items-center gap-1.5 rounded-sm border border-zinc-700 bg-zinc-950/60 py-1 pr-1 pl-2 text-xs" data-test="whos-here-{{ $survivor->id }}">
                                    <a href="{{ route('survivors.show', $survivor) }}" class="font-medium text-ez-ink hover:underline" wire:navigate><x-survivor-name :user="$survivor" /></a>
                                    @if ($survivor->display_title)
                                        <span class="text-[10px] text-amber-300/90">{{ $survivor->display_title }}</span>
                                    @endif
                                    @if ($city?->has_trade_post && $player->canPerformTask('trade_create'))
                                        <button type="button" x-data @click="$dispatch('ez-open-pda', { tab: 'trade' })" class="rounded-sm border border-emerald-400/40 px-1.5 py-0.5 font-mono text-[10px] uppercase tracking-wide text-emerald-300 hover:border-emerald-400" data-test="whos-here-trade-{{ $survivor->id }}">Trade</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            {{-- Supplies: eat and patch up without leaving your place on the page --}}
            <section class="ez-panel min-w-0 p-5 sm:p-6" data-work-live="supplies" data-test="survivor-supplies">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="ez-label">Field kit</p>
                        <h2 class="ez-display mt-1 text-3xl text-ez-ink">Rations &amp; medical</h2>
                    </div>
                    <p class="max-w-56 text-right text-xs text-ez-muted">Your health, hunger and fatigue are always on the bar at the top.</p>
                </div>

                <div class="mt-5">
                    <p class="ez-label">Rations</p>
                    @if ($condition['foods'] !== [])
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach ($condition['foods'] as $food)
                                <form method="POST" action="{{ route('food.eat') }}" class="ez-card flex items-center gap-3 p-2.5" data-quick-action>
                                    @csrf
                                    <input type="hidden" name="item_id" value="{{ $food['item_id'] }}">
                                    <img src="{{ $food['image_url'] }}" alt="" loading="lazy" decoding="async" width="48" height="48" class="size-12 shrink-0 rounded-sm border border-zinc-700 object-cover">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-ez-ink">{{ $food['name'] }} <span class="font-mono text-ez-muted">×<span data-quick-count>{{ $food['owned'] }}</span></span></p>
                                        <p class="text-xs text-ez-muted">
                                            {{ collect(['Health +'.$food['health_restored'] => $food['health_restored'], 'Hunger -'.$food['hunger_restored'] => $food['hunger_restored'], 'Fatigue -'.$food['fatigue_restored'] => $food['fatigue_restored']])->filter()->keys()->implode(' · ') }}
                                        </p>
                                    </div>
                                    <flux:button type="submit" size="sm" data-test="eat-{{ $food['item_id'] }}">Eat</flux:button>
                                </form>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-2 rounded-sm border border-dashed border-zinc-600 p-3 text-sm text-ez-muted">
                            No food in your pack. Cook borscht in Kyiv, buy rations at a trade post bazaar, or bring back fish from your runs.
                        </p>
                    @endif

                    @if ($condition['medical_items'] !== [])
                        <p class="ez-label mt-4">Medical</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2" data-test="medical-items">
                            @foreach ($condition['medical_items'] as $medicalItem)
                                <form method="POST" action="{{ route('medical.use') }}" class="ez-card flex items-center gap-3 !border-red-400/40 p-2.5" data-quick-action>
                                    @csrf
                                    <input type="hidden" name="item_id" value="{{ $medicalItem['item_id'] }}">
                                    <img src="{{ $medicalItem['image_url'] }}" alt="" loading="lazy" decoding="async" width="48" height="48" class="size-12 shrink-0 rounded-sm border border-red-400/40 object-cover">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-ez-ink">{{ $medicalItem['name'] }} <span class="font-mono text-ez-muted">×<span data-quick-count>{{ $medicalItem['owned'] }}</span></span></p>
                                        <p class="text-xs text-red-300">Health +{{ $medicalItem['health_restored'] }}</p>
                                    </div>
                                    <flux:button type="submit" size="sm" data-test="use-medical-{{ $medicalItem['item_id'] }}">Use</flux:button>
                                </form>
                            @endforeach
                        </div>
                    @elseif ($condition['health']['value'] < $condition['health']['maximum'])
                        <p class="mt-2 rounded-sm border border-dashed border-zinc-600 p-3 text-sm text-ez-muted">
                            No medical supplies. Raid pharmacies in Kyiv, roll bandages in Warsaw, buy them at a bazaar, or pay a field clinic in Kyiv or Warsaw to patch you up.
                        </p>
                    @endif
                </div>

                <details class="group mt-4 text-sm text-ez-muted">
                    <summary class="ez-label cursor-pointer list-none hover:!text-ez-ink"><span class="group-open:hidden">+ How condition works</span><span class="hidden group-open:inline">− How condition works</span></summary>
                    <p class="mt-2 leading-6">Work and travel make you hungry and tired. You can keep going, but every timer runs slower, and pushing on while starving or spent wears down your health. Eat to ease hunger, and patch up wounds with medical supplies or at a field clinic. Fatigue fades and wounds slowly mend while you rest between jobs, unless you are starving. If your health reaches zero, you die. Worn gear can ease hunger and fatigue and boost healing: see Gear on your PDA.</p>
                </details>
            </section>
        </div>

        @if ($quest_step_actions->isNotEmpty())
            {{-- Field contacts: notes pinned in the survivor's journal --}}
            <section>
                <div class="mb-5 flex items-end justify-between gap-4">
                    <div>
                        <p class="ez-label">Active quest objectives available at this location.</p>
                        <h2 class="ez-display mt-1 text-3xl text-ez-ink">Field contacts</h2>
                    </div>
                </div>

                <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($quest_step_actions as $entry)
                        <div @class(['ez-paper p-5', '-rotate-[0.6deg]' => $loop->odd, 'rotate-[0.5deg]' => $loop->even])>
                            <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.2em] text-ez-stamp">{{ $entry['quest_name'] }}</p>
                            <h3 class="mt-2 text-2xl leading-tight font-semibold text-ez-paper-ink">{{ $entry['step']->person_of_interest }}</h3>
                            @if (count($entry['requirements']) > 0)
                                <p class="mt-2 text-sm text-ez-paper-muted">Requires: <span class="font-medium text-ez-stamp">{{ collect($entry['requirements'])->map(fn ($requirement) => $requirement['item']?->name.' ×'.$requirement['quantity'])->implode(', ') }}</span></p>
                            @endif
                            <form method="POST" action="{{ route('quest-step.interact', $entry['step']) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="inline-flex min-h-10 items-center rounded-sm bg-ez-paper-ink px-4 py-2 font-mono text-sm text-ez-paper transition hover:bg-black">
                                    {{ $entry['step']->action_label }}
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- City actions: pins on the local map --}}
        <section class="ez-deferred">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="ez-label">Every action grants XP and loot tied to the current city.</p>
                    <h2 class="ez-display mt-1 text-3xl text-ez-ink">City actions</h2>
                </div>
                <p class="flex items-center gap-4 font-mono text-[11px] text-ez-muted">
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-ez-signal" aria-hidden="true"></span>Safe work</span>
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-ez-heat" aria-hidden="true"></span>Combat risk</span>
                </p>
            </div>

            <div class="grid gap-5 md:grid-cols-2 2xl:grid-cols-3" data-work-live="city-actions">
                @foreach ($actions as $entry)
                    @php($isHostile = $entry['enemies'] !== [])
                    <div @class(['ez-card ez-pin flex min-w-0 flex-col gap-3 p-4 pt-5', 'ez-pin-heat ez-heat' => $isHostile, 'opacity-80' => ! $entry['available']])>
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-lg leading-tight font-semibold text-ez-ink">{{ $entry['action']->label }}</h3>
                            <span @class([
                                'shrink-0 rounded-sm border px-2 py-0.5 font-mono text-[10px] uppercase tracking-wider',
                                'border-zinc-600 text-ez-muted' => $entry['action']->risk_level === 'low',
                                'border-amber-400/50 text-amber-300' => $entry['action']->risk_level === 'medium',
                                'border-red-400/60 text-red-300' => ! in_array($entry['action']->risk_level, ['low', 'medium'], true),
                            ])>{{ Str::headline($entry['action']->risk_level) }}</span>
                        </div>
                        <p class="text-sm text-ez-muted">{{ $entry['action']->description }}</p>
                        <p class="font-mono text-[11px] uppercase tracking-[0.12em] text-zinc-400">
                            {{ $entry['action']->skill?->display_name }} · level {{ $entry['required_level'] }} required · reward {{ collect([$entry['reward_item_name'] ?? data_get($entry['action']->reward_profile, 'item_key'), data_get($entry['action']->reward_profile, 'health') ? 'health +'.data_get($entry['action']->reward_profile, 'health') : null])->filter()->implode(', ') }}
                        </p>
                        <div class="grid gap-1 text-xs">
                            <p class="text-ez-muted" data-test="action-costs-{{ $entry['action']->action_key }}">
                                Each cycle: hunger +{{ $entry['action']->hunger_cost }} · fatigue +{{ $entry['action']->fatigue_cost }}
                            </p>
                            @if ($isHostile)
                                <div class="grid gap-1.5" data-test="action-enemies-{{ $entry['action']->action_key }}">
                                    <p class="flex items-start gap-1 text-red-300">
                                        <flux:icon.exclamation-triangle variant="micro" class="mt-px shrink-0" />
                                        <span>Fight: {{ collect($entry['enemies'])->pluck('name')->implode(', ') }} · each cycle is one round, and you can get hurt</span>
                                    </p>
                                    @foreach ($entry['enemies'] as $enemy)
                                        <x-fight-odds :enemy="$enemy" data-test="fight-odds-{{ $entry['action']->action_key }}-{{ $loop->index }}" />
                                    @endforeach
                                </div>
                            @endif
                            @if (count($entry['required_items']) > 0)
                                <p class="text-ez-muted" data-test="required-items-{{ $entry['action']->action_key }}">
                                    Uses:
                                    @foreach ($entry['required_items'] as $requiredItem)
                                        <span @class([
                                            'text-emerald-300' => $requiredItem['owned'] >= $requiredItem['quantity'],
                                            'text-amber-300' => $requiredItem['owned'] < $requiredItem['quantity'],
                                        ])>{{ $requiredItem['item']->name }} ×{{ $requiredItem['quantity'] }} ({{ $requiredItem['owned'] }} carried)</span>@if (! $loop->last), @endif
                                    @endforeach
                                </p>
                            @endif
                            @if (count($entry['required_gear']) > 0)
                                <p class="text-ez-muted" data-test="required-gear-{{ $entry['action']->action_key }}">
                                    Wear:
                                    @foreach ($entry['required_gear'] as $requiredGear)
                                        <span @class([
                                            'text-emerald-300' => $requiredGear['worn'],
                                            'text-amber-300' => ! $requiredGear['worn'],
                                        ])>{{ $requiredGear['item']->name }} ({{ $requiredGear['worn'] ? 'worn' : 'not worn' }})</span>@if (! $loop->last), @endif
                                    @endforeach
                                </p>
                            @endif
                        </div>

                        @if ($entry['gear_speed_percent'] > 0)
                            <p class="text-xs text-emerald-300" data-test="action-gear-{{ $entry['action']->action_key }}">Your gear makes this {{ $entry['gear_speed_percent'] }}% faster.</p>
                        @endif

                        <form method="POST" action="{{ route('city-action.store') }}" class="mt-auto pt-1">
                            @csrf
                            <input type="hidden" name="city_action_id" value="{{ $entry['action']->id }}">
                            @if ($entry['available'])
                                <flux:button type="submit" :variant="$isHostile ? 'danger' : 'primary'" class="w-full" data-test="action-{{ $entry['action']->action_key }}">Begin work</flux:button>
                            @else
                                <div title="{{ $entry['unavailable_reason'] }}">
                                    <flux:button type="submit" class="w-full" disabled aria-describedby="action-reason-{{ $entry['action']->id }}" data-test="action-{{ $entry['action']->action_key }}">{{ $entry['unavailable_label'] }}</flux:button>
                                </div>
                                <p id="action-reason-{{ $entry['action']->id }}" class="mt-2 flex items-start gap-1.5 text-xs text-ez-muted" data-test="action-reason-{{ $entry['action']->action_key }}">
                                    <flux:icon.information-circle variant="micro" class="mt-px shrink-0 text-amber-300" />
                                    <span>{{ $entry['unavailable_reason'] }}</span>
                                </p>
                            @endif
                        </form>
                        @if ($active_work && $active_work['type'] === 'city_action' && $active_work['can_queue'])
                            @if (($active_work['queued_action']['id'] ?? null) === $entry['action']->id)
                                <p class="font-mono text-[11px] uppercase tracking-wider text-ez-signal" data-test="queued-{{ $entry['action']->action_key }}">Queued · starts when this loop ends</p>
                            @else
                                <form method="POST" action="{{ route('work.queue') }}">
                                    @csrf
                                    <input type="hidden" name="city_action_id" value="{{ $entry['action']->id }}">
                                    <flux:button type="submit" size="sm" variant="ghost" class="w-full" data-test="queue-{{ $entry['action']->action_key }}">{{ $active_work['queued_action'] ? 'Queue this instead' : 'Queue next' }}</flux:button>
                                </form>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        @if ($brain_scorcher)
            {{-- Brain Scorcher: seen through a thermal scope --}}
            <div
                x-data="{
                    offerings: @js($brain_scorcher['offerings']),
                    itemId: @js($brain_scorcher['offerings'][0]['item_id'] ?? null),
                    quantity: 1,
                    get offering() {
                        return this.offerings.find((offering) => offering.item_id === Number(this.itemId)) ?? null;
                    },
                    get odds() {
                        if (! this.offering) {
                            return null;
                        }

                        const quantities = Object.keys(this.offering.odds_by_quantity).map(Number);
                        const quantity = Math.min(Math.max(1, Number(this.quantity) || 1), Math.max(...quantities));

                        return this.offering.odds_by_quantity[quantity];
                    }
                }"
                class="ez-panel ez-deferred relative overflow-hidden !border-fuchsia-400/40 bg-[radial-gradient(ellipse_at_90%_110%,rgb(224_69_43/0.28),transparent_55%),radial-gradient(ellipse_at_0%_0%,rgb(107_26_143/0.45),transparent_60%)] p-5 sm:p-6"
                data-test="brain-scorcher"
            >
                <div class="ez-sweep pointer-events-none absolute inset-0" aria-hidden="true"></div>
                <div class="relative flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="ez-label !text-fuchsia-300">High risk · high reward</p>
                        <h2 class="ez-display mt-2 bg-linear-to-r from-amber-100 via-amber-400 to-red-500 bg-clip-text text-4xl text-transparent sm:text-5xl">The Brain Scorcher</h2>
                        <p class="mt-3 max-w-2xl text-sm text-ez-muted">
                            A Soviet psi-emitter still crackles under the cooling towers. Feed it an offering and it may hand back something worse, the same, something better, a Scorched item found nowhere else, or nothing at all. Rarer items and bigger offerings run hotter.
                        </p>
                    </div>
                    <span class="rounded-sm border border-fuchsia-400/50 px-2.5 py-1 font-mono text-xs text-fuchsia-200">{{ $brain_scorcher['duration_seconds'] }}s burn</span>
                </div>

                @if (count($brain_scorcher['offerings']) === 0)
                    <p class="relative mt-5 rounded-sm border border-dashed border-zinc-600 p-4 text-sm text-ez-muted">
                        Your pack is empty. Bring something to burn.
                    </p>
                @else
                    <form method="POST" action="{{ route('brain-scorcher.store') }}" class="relative mt-5 grid gap-5 lg:grid-cols-[1fr_1.2fr]">
                        @csrf

                        <div class="space-y-4">
                            <flux:field>
                                <flux:label>Offering</flux:label>
                                <flux:select name="item_id" x-model="itemId" data-test="brain-scorcher-item">
                                    @foreach ($brain_scorcher['offerings'] as $offering)
                                        <flux:select.option value="{{ $offering['item_id'] }}">{{ $offering['name'] }} ({{ $offering['rarity'] }}) · {{ $offering['owned'] }} carried</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            <flux:field>
                                <flux:label>Quantity</flux:label>
                                <flux:input type="number" name="quantity" min="1" x-model="quantity" x-bind:max="offering?.owned" data-test="brain-scorcher-quantity" />
                                <flux:description>More copies raise the odds, up to {{ \App\Actions\Game\FeedBrainScorcher::MAX_EFFECTIVE_QUANTITY }}. You get one item back at most.</flux:description>
                            </flux:field>

                            <flux:button type="submit" variant="primary" :disabled="! $brain_scorcher['available']" data-test="brain-scorcher-submit">
                                {{ $brain_scorcher['available'] ? 'Feed the Brain Scorcher' : 'Unavailable' }}
                            </flux:button>
                            @if (! $brain_scorcher['available'] && $city_action_restriction)
                                <p class="flex items-start gap-1.5 text-xs text-ez-muted" data-test="brain-scorcher-reason">
                                    <flux:icon.information-circle variant="micro" class="mt-px shrink-0 text-amber-300" />
                                    <span>{{ $city_action_restriction }}</span>
                                </p>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 content-start gap-px overflow-hidden rounded-sm border border-zinc-700 bg-zinc-700 text-sm sm:grid-cols-5" x-show="odds">
                            @foreach (['nothing' => 'Burned', 'downgrade' => 'Worse', 'same' => 'Same', 'upgrade' => 'Better', 'jackpot' => 'Scorched'] as $outcome => $label)
                                <div @class([
                                    'p-3',
                                    'bg-ez-ground/90' => $outcome !== 'jackpot',
                                    'col-span-2 bg-fuchsia-950/90 sm:col-span-1' => $outcome === 'jackpot',
                                ])>
                                    <p class="ez-label">{{ $label }}</p>
                                    <p @class(['ez-numeral mt-1 text-4xl', 'text-ez-ink' => $outcome !== 'jackpot', 'text-amber-300' => $outcome === 'jackpot']) x-text="(odds?.{{ $outcome }} ?? 0) + '%'"></p>
                                </div>
                            @endforeach
                        </div>
                    </form>
                @endif
            </div>
        @endif

        @if ($library)
            {{-- The Gdansk library: lessons in any skill, paid for in goods --}}
            <div
                x-data="{
                    payments: @js($library['payments']),
                    itemId: @js($library['payments'][0]['item_id'] ?? null),
                    quantity: 1,
                    get payment() {
                        return this.payments.find((payment) => payment.item_id === Number(this.itemId)) ?? null;
                    },
                    get xp() {
                        return this.payment ? this.payment.xp_per_item * Math.max(1, Number(this.quantity) || 1) : 0;
                    },
                    get minutes() {
                        return Math.ceil((this.xp * {{ $library['seconds_per_xp'] }}) / 60);
                    }
                }"
                class="ez-panel relative overflow-hidden !border-emerald-400/40 bg-[radial-gradient(ellipse_at_0%_0%,rgb(16_185_129/0.18),transparent_60%)] p-5 sm:p-6"
                data-test="library"
            >
                <div class="relative flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="ez-label !text-emerald-300">Lessons · any skill</p>
                        <h2 class="ez-display mt-2 text-4xl text-ez-ink sm:text-5xl">The Shipyard Library</h2>
                        <p class="mt-3 max-w-2xl text-sm text-ez-muted">
                            An old naval college reading room, kept dry by a retired harbour engineer. Pay her in goods and she will teach you any skill from level 1. It costs more than learning on the job, and lessons take time, but it gets a skill started when no work here will take you yet.
                        </p>
                    </div>
                    <span class="rounded-sm border border-emerald-400/50 px-2.5 py-1 font-mono text-xs text-emerald-200">{{ $library['seconds_per_xp'] }}s per XP</span>
                </div>

                @if (count($library['payments']) === 0)
                    <p class="relative mt-5 rounded-sm border border-dashed border-zinc-600 p-4 text-sm text-ez-muted">
                        You have nothing the librarian will take. Bring goods to pay for a lesson.
                    </p>
                @else
                    <form method="POST" action="{{ route('library.store') }}" class="relative mt-5 grid gap-5 lg:grid-cols-[1fr_1.2fr]">
                        @csrf

                        <div class="space-y-4">
                            <flux:field>
                                <flux:label>Skill</flux:label>
                                <flux:select name="skill_id" data-test="library-skill">
                                    @foreach ($library['skills'] as $librarySkill)
                                        <flux:select.option value="{{ $librarySkill['skill_id'] }}">{{ $librarySkill['name'] }} · level {{ $librarySkill['level'] }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            <flux:field>
                                <flux:label>Payment</flux:label>
                                <flux:select name="item_id" x-model="itemId" data-test="library-item">
                                    @foreach ($library['payments'] as $payment)
                                        <flux:select.option value="{{ $payment['item_id'] }}">{{ $payment['name'] }} ({{ $payment['rarity'] }}, {{ $payment['xp_per_item'] }} XP each) · {{ $payment['owned'] }} carried</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            <flux:field>
                                <flux:label>Quantity</flux:label>
                                <flux:input type="number" name="quantity" min="1" x-model="quantity" x-bind:max="payment?.max_quantity" data-test="library-quantity" />
                                <flux:description>Rarer goods teach more. One lesson teaches at most {{ $library['max_xp'] }} XP. You pay when the lesson ends.</flux:description>
                            </flux:field>

                            <flux:button type="submit" variant="primary" :disabled="! $library['available']" data-test="library-submit">
                                {{ $library['available'] ? 'Take the lesson' : 'Unavailable' }}
                            </flux:button>
                        </div>

                        <div class="grid grid-cols-2 content-start gap-px overflow-hidden rounded-sm border border-zinc-700 bg-zinc-700 text-sm">
                            <div class="bg-ez-ground/90 p-3">
                                <p class="ez-label">Experience</p>
                                <p class="ez-numeral mt-1 text-4xl text-emerald-300" x-text="xp + ' XP'"></p>
                            </div>
                            <div class="bg-ez-ground/90 p-3">
                                <p class="ez-label">Lesson length</p>
                                <p class="ez-numeral mt-1 text-4xl text-ez-ink" x-text="'~' + minutes + ' min'"></p>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        @endif

        <x-pda
            :alerts="$alerts"
            :player="$player"
            :city="$city"
            :country="$country"
            :highlight-tab="$first_day['tab'] ?? null"
        />
    </div>
</x-layouts::app>
