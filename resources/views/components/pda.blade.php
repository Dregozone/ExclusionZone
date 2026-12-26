@props([
    'alerts',
    'player',
    'city',
    'country',
    'highlightTab' => null,
])

@php
    $isStaff = $player->isModerator() || $player->isAdmin();
    $tabs = collect([
        'skills' => ['Skills', 'Skill Tracker', 'M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.627 48.627 0 0 1 12 20.904a48.627 48.627 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 3.741-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5'],
        'pack' => ['Pack', 'Inventory', 'M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z'],
        'gear' => ['Gear', 'Worn Gear', 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z'],
        'bazaar' => ['Bazaar', 'Bazaar', 'M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z'],
        'radio' => ['Radio', 'Radio Comms', 'M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z'],
        'trade' => ['Trade', 'Trade Board', 'M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5'],
        'contracts' => ['Jobs', 'Contracts', 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z'],
        'achievements' => ['Feats', 'Achievements', 'M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0'],
        'crew' => ['Crew', 'Crew', 'M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z'],
        'premium' => ['Premium', 'Cosmetics', 'M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z'],
        'admin' => ['Admin', 'Admin Console', 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z'],
    ])->when(! $isStaff, fn ($tabs) => $tabs->except('admin'));
    $alertTotal = array_sum($alerts);
@endphp

<div
    x-data="{
        open: sessionStorage.getItem('pda_open') === 'true',
        tab: @js($highlightTab) ?? (@js($tabs->keys()).includes(sessionStorage.getItem('pda_tab')) ? sessionStorage.getItem('pda_tab') : 'pack'),
        tabNames: @js($tabs->map(fn (array $tab): string => $tab[1])),
        alerts: @js($alerts),
        lazyTabs: @js(\App\Actions\Game\BuildCityMenuData::LAZY_PDA_TABS),
        loadedTabs: {},
        get alertTotal() {
            return Object.values(this.alerts).reduce((total, count) => total + count, 0);
        },
        init() {
            this.$watch('open', v => { sessionStorage.setItem('pda_open', v); this.seeCurrentTab(); this.loadCurrentTab(); });
            this.$watch('tab', v => { sessionStorage.setItem('pda_tab', v); this.seeCurrentTab(); this.showCurrentTab(); this.loadCurrentTab(); });
            this.$watch('open', v => v && this.$nextTick(() => this.showCurrentTab()));
            {{-- Keyboard and screen reader users land on the open tab, and go back to the PDA button on closing. --}}
            this.$watch('open', v => this.$nextTick(() => v
                ? this.$root.querySelector('[role=tab][aria-selected=true]')?.focus({ preventScroll: true })
                : this.$refs.toggle?.focus({ preventScroll: true })));
            this.$nextTick(() => { this.seeCurrentTab(); this.loadCurrentTab(); });

            {{-- After eating, trading or a work cycle, tabs already opened are fetched again so they show what really happened. --}}
            window.addEventListener('ez:live-refreshed', () => {
                Object.keys(this.loadedTabs).forEach((lazyTab) => this.loadTab(lazyTab));
            });

            {{-- Counts come back with every live refresh of the city menu, such as after eating or a work cycle. --}}
            window.addEventListener('ez:live-refreshed', (event) => {
                const fresh = event.detail.page.querySelector('[data-pda-alerts]');

                if (fresh === null) {
                    return;
                }

                this.applyCounts(JSON.parse(fresh.dataset.pdaAlerts));
            });

            {{-- Without a live broadcasting connection, ask for fresh counts every minute while the page is on screen. --}}
            setInterval(() => this.poll(), 60000);
            document.addEventListener('visibilitychange', () => this.poll());

            {{-- With live broadcasting, a new message or trade change raises the bell straight away. --}}
            if (window.Echo) {
                try {
                    @if ($player->canPerformTask('chat_send'))
                        @foreach (array_filter(['radio', $city ? \App\Models\RadioMessage::channelNameFor($city->id) : null]) as $radioChannel)
                            window.Echo.private(@js($radioChannel)).listen('RadioMessageSent', (event) => {
                                if (event.user_id !== {{ $player->id }}) {
                                    this.raise('radio');
                                }
                            });
                        @endforeach
                    @endif
                    @if ($player->canPerformTask('trade_create'))
                        window.Echo.private('App.Models.User.{{ $player->id }}').listen('TradeUpdated', () => this.raise('trade'));
                    @endif
                    @if ($player->canPerformTask('combat_initiate'))
                        window.Echo.private('App.Models.User.{{ $player->id }}').listen('DuelUpdated', (event) => ['pending', 'fought'].includes(event.status) && this.raise('trade'));
                    @endif
                } catch {}
            }
        },
        {{-- Heavy tabs are fetched the first time they are opened, so the city menu itself stays small and quick. --}}
        loadCurrentTab() {
            if (this.open && this.lazyTabs.includes(this.tab) && ! this.loadedTabs[this.tab]) {
                this.loadTab(this.tab);
            }
        },
        async loadTab(lazyTab) {
            this.loadedTabs[lazyTab] = true;

            try {
                const response = await fetch(@js(route('pda-tabs.show', '__tab__')).replace('__tab__', lazyTab), {
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    throw new Error(response.statusText);
                }

                this.$root.querySelector(`[data-pda-lazy='${lazyTab}']`).innerHTML = await response.text();
            } catch {
                this.loadedTabs[lazyTab] = false;
                this.$root.querySelector(`[data-pda-lazy='${lazyTab}']`).innerHTML = '<p class=\'px-4 py-16 text-center font-mono text-[10px] uppercase tracking-[0.3em] text-red-300\'>No signal. Close and reopen the tab to try again.</p>';
            }
        },
        isBroadcasting() {
            return window.Echo?.connector?.pusher?.connection?.state === 'connected';
        },
        async poll() {
            if (document.hidden || this.isBroadcasting()) {
                return;
            }

            try {
                const response = await fetch(@js(route('pda-alerts.index')), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (response.ok) {
                    this.applyCounts(await response.json());
                }
            } catch {}
        },
        applyCounts(counts) {
            Object.keys(counts).forEach((alertTab) => {
                if (! (this.open && this.tab === alertTab)) {
                    this.alerts[alertTab] = counts[alertTab];
                }
            });
        },
        raise(alertTab) {
            if (this.open && this.tab === alertTab) {
                this.markSeen(alertTab);

                return;
            }

            this.alerts[alertTab] = (this.alerts[alertTab] ?? 0) + 1;
        },
        {{-- On a narrow phone the tab bar scrolls sideways, so keep the open tab in view. --}}
        showCurrentTab() {
            this.$root.querySelector('[role=tab][aria-selected=true]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        },
        seeCurrentTab() {
            if (this.open && (this.alerts[this.tab] ?? 0) > 0) {
                this.markSeen(this.tab);
            }
        },
        markSeen(alertTab) {
            this.alerts[alertTab] = 0;
            window.Livewire?.dispatch('pda-tab-seen', { tab: alertTab });

            {{-- The radio and trade tabs are lazy Livewire components that hear the event above only once loaded, so tell the server too. --}}
            fetch(@js(route('pda-alerts.seen', '__tab__')).replace('__tab__', alertTab), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), Accept: 'application/json' },
                credentials: 'same-origin',
            }).catch(() => {});
        },
    }"
    @keydown.escape.window="open = false"
    @ez-open-pda.window="tab = $event.detail.tab; open = true"
>
    {{-- Floating toggle button, with a red bell when something on the PDA needs a look --}}
    <button
        @click="open = !open"
        type="button"
        x-ref="toggle"
        :aria-expanded="open.toString()"
        aria-controls="pda-device"
        class="fixed right-[max(1rem,env(safe-area-inset-right))] bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 flex min-h-12 items-center gap-2.5 rounded-sm border px-4 py-3 font-mono text-sm tracking-widest shadow-lg transition-colors select-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
        :class="open
            ? 'bg-zinc-800 border-emerald-400 text-emerald-300 shadow-[0_0_24px_rgba(111,211,200,0.35)]'
            : 'bg-zinc-900 border-emerald-400/60 text-emerald-300 shadow-[0_0_18px_rgba(111,211,200,0.18)] hover:border-emerald-400 hover:shadow-[0_0_24px_rgba(111,211,200,0.35)]'"
    >
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 8.25h3v.008h-3V9.75Z" />
        </svg>
        <span class="hidden sm:inline" x-text="open ? '[ CLOSE PDA ]' : '[ OPEN PDA ]'"></span>
        <span class="sm:hidden" x-text="open ? 'CLOSE' : 'PDA'"></span>
        <span
            x-show="alertTotal > 0"
            @if ($alertTotal === 0) x-cloak @endif
            class="absolute -top-2.5 -right-2.5 flex h-6 min-w-6 items-center justify-center gap-0.5 rounded-full bg-red-600 px-1.5 text-[11px] font-bold tracking-normal text-white shadow-[0_0_12px_rgba(239,68,68,0.6)] ring-2 ring-ez-ground"
            data-test="pda-alert-badge"
        >
            <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 2a6 6 0 0 0-6 6c0 1.887-.454 3.665-1.257 5.234a.75.75 0 0 0 .515 1.076 32.91 32.91 0 0 0 3.256.508 3.5 3.5 0 0 0 6.972 0 32.903 32.903 0 0 0 3.256-.508.75.75 0 0 0 .515-1.076A11.448 11.448 0 0 1 16 8a6 6 0 0 0-6-6ZM8.05 14.943a33.54 33.54 0 0 0 3.9 0 2 2 0 0 1-3.9 0Z" clip-rule="evenodd" /></svg>
            <span x-text="alertTotal > 9 ? '9+' : alertTotal">{{ $alertTotal > 9 ? '9+' : $alertTotal }}</span>
            <span class="sr-only">new on your PDA</span>
        </span>
    </button>

    {{-- Backdrop --}}
    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition-opacity ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="open = false"
        class="fixed inset-0 z-40 bg-ez-ground/80"
        aria-hidden="true"
    ></div>
    {{-- PDA Device --}}
    <div
        id="pda-device"
        role="dialog"
        aria-modal="true"
        aria-label="Field PDA"
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="fixed inset-x-2 top-2 bottom-2 z-50 flex flex-col sm:inset-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:h-[85dvh] sm:w-auto sm:min-w-0 sm:aspect-[11/20] {{-- sm:max-w-2xl --}}"
    >
        {{-- Outer device body (metallic grey casing) --}}
        @php($pdaSkin = $player->equippedCosmetic('pdaSkin'))
        <div @if ($pdaSkin) data-pda-skin="{{ $pdaSkin->styleKey() }}" @endif class="{{ $pdaSkin ? 'ez-pda-'.$pdaSkin->styleKey() : '' }} relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-[2rem] bg-linear-to-b from-[#46524f] via-[#27302f] to-[#121817] p-3.5 pb-4 pt-2.5 shadow-[0_25px_80px_rgba(0,0,0,0.9),inset_0_1px_1px_rgba(255,255,255,0.18),inset_0_-2px_4px_rgba(0,0,0,0.3)] ring-1 ring-white/10">

            {{-- Corner screws (decorative) --}}
            <div class="absolute top-2.5 left-2.5 h-3 w-3 rounded-full bg-linear-to-br from-[#5b6866] to-[#1c2423] shadow-[inset_0_1px_2px_rgba(0,0,0,0.8),0_0.5px_0_rgba(255,255,255,0.2)]" aria-hidden="true"></div>
            <div class="absolute top-2.5 right-2.5 h-3 w-3 rounded-full bg-linear-to-br from-[#5b6866] to-[#1c2423] shadow-[inset_0_1px_2px_rgba(0,0,0,0.8),0_0.5px_0_rgba(255,255,255,0.2)]" aria-hidden="true"></div>
            <div class="absolute bottom-3 left-2.5 h-3 w-3 rounded-full bg-linear-to-br from-[#5b6866] to-[#1c2423] shadow-[inset_0_1px_2px_rgba(0,0,0,0.8),0_0.5px_0_rgba(255,255,255,0.2)]" aria-hidden="true"></div>
            <div class="absolute bottom-3 right-2.5 h-3 w-3 rounded-full bg-linear-to-br from-[#5b6866] to-[#1c2423] shadow-[inset_0_1px_2px_rgba(0,0,0,0.8),0_0.5px_0_rgba(255,255,255,0.2)]" aria-hidden="true"></div>

            {{-- Device header strip --}}
            <div class="mb-2 flex items-center justify-between px-4" aria-hidden="true">
                <div class="flex items-center gap-2">
                    <div class="h-2 w-2 rounded-full bg-emerald-400 shadow-[0_0_6px_rgba(52,211,153,0.85)]"></div>
                    <span class="font-mono text-[10px] uppercase tracking-[0.25em] text-zinc-400">EX-PDA · MK VII</span>
                </div>
                <div class="flex items-center gap-2">
                    {{-- Signal bars --}}
                    <div class="flex items-end gap-[2px]">
                        <div class="h-[5px] w-[3px] rounded-[1px] bg-zinc-500"></div>
                        <div class="h-[8px] w-[3px] rounded-[1px] bg-zinc-500"></div>
                        <div class="h-[11px] w-[3px] rounded-[1px] bg-zinc-500"></div>
                        <div class="h-[13px] w-[3px] rounded-[1px] bg-zinc-400"></div>
                    </div>
                    {{-- Battery --}}
                    <div class="flex items-center gap-[1px]">
                        <div class="flex h-[11px] w-[18px] items-center rounded-[2px] border border-zinc-500 p-[2px]">
                            <div class="h-full w-3/4 rounded-[1px] bg-emerald-500"></div>
                        </div>
                        <div class="h-[6px] w-[2px] rounded-r bg-zinc-500"></div>
                    </div>
                </div>
            </div>

            {{-- Screen bezel --}}
            <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-[1.5rem] bg-zinc-900 p-2.5 shadow-[inset_0_3px_8px_rgba(0,0,0,0.9),inset_0_-1px_2px_rgba(255,255,255,0.04)]">

                {{-- Screen --}}
                <div class="ez-scanlines flex min-h-0 flex-1 flex-col overflow-hidden rounded-[1.1rem] bg-zinc-950">

                    {{-- Status bar --}}
                    <div class="flex shrink-0 items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/50 px-4 py-2">
                        <span class="truncate font-mono text-xs text-emerald-400">{{ $city?->city ?? 'UNKNOWN' }}</span>
                        @if ($country)
                            <span class="text-xs text-zinc-700">·</span>
                            <span class="truncate font-mono text-xs text-zinc-500">{{ strtoupper($country->country) }}</span>
                        @endif
                        <span class="ml-auto mr-3 shrink-0 font-mono text-[10px] uppercase tracking-wide text-zinc-600" x-text="tabNames[tab] ?? ''"></span>
                        <button
                            @click="open = false"
                            type="button"
                            class="shrink-0 rounded p-0.5 text-zinc-600 transition-colors hover:text-zinc-400 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500"
                            aria-label="Close PDA"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {{-- Tab content area --}}
                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain scroll-smooth motion-reduce:scroll-auto focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-emerald-500" tabindex="0" aria-label="PDA screen">
                        {{-- SKILLS tab --}}
                        <div x-show="tab === 'skills'" role="tabpanel" id="pda-panel-skills" aria-labelledby="pda-tab-skills" data-pda-lazy="skills" data-test="pda-panel-skills">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>


                        {{-- PACK (inventory) tab: pictures at a glance, tap one for the details --}}
                        <div x-show="tab === 'pack'" role="tabpanel" id="pda-panel-pack" aria-labelledby="pda-tab-pack" data-pda-lazy="pack" data-test="pda-panel-pack">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- GEAR tab: what the survivor wears, and what it does --}}
                        <div x-show="tab === 'gear'" role="tabpanel" id="pda-panel-gear" aria-labelledby="pda-tab-gear" data-pda-lazy="gear" data-test="pda-panel-gear">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- BAZAAR tab: buy and sell for scrip at a trade post --}}
                        <div x-show="tab === 'bazaar'" role="tabpanel" id="pda-panel-bazaar" aria-labelledby="pda-tab-bazaar" data-pda-lazy="bazaar" data-test="pda-panel-bazaar">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>
                        {{-- RADIO tab --}}
                        <div x-show="tab === 'radio'" role="tabpanel" id="pda-panel-radio" aria-labelledby="pda-tab-radio" class="h-full">
                            <livewire:radio-chat lazy />
                        </div>

                        {{-- TRADE tab --}}
                        <div x-show="tab === 'trade'" role="tabpanel" id="pda-panel-trade" aria-labelledby="pda-tab-trade" class="h-full">
                            <livewire:trade-board lazy />
                        </div>

                        {{-- CONTRACTS / JOBS tab --}}
                        <div x-show="tab === 'contracts'" role="tabpanel" id="pda-panel-contracts" aria-labelledby="pda-tab-contracts" data-pda-lazy="contracts" data-test="pda-panel-contracts">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- ACHIEVEMENTS tab: unlocked feats with their dates, locked ones with what they need, hidden ones as ??? --}}
                        <div x-show="tab === 'achievements'" role="tabpanel" id="pda-panel-achievements" aria-labelledby="pda-tab-achievements" data-pda-lazy="achievements" data-test="pda-panel-achievements">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- CREW tab: the survivor's crew, or invites waiting for an answer and a way to found one --}}
                        <div x-show="tab === 'crew'" role="tabpanel" id="pda-panel-crew" aria-labelledby="pda-tab-crew" data-pda-lazy="crew" data-test="pda-panel-crew">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- PREMIUM (cosmetics) tab --}}
                        <div x-show="tab === 'premium'" role="tabpanel" id="pda-panel-premium" aria-labelledby="pda-tab-premium" data-pda-lazy="premium" data-test="pda-panel-premium">
                            <div class="flex items-center justify-center gap-2 py-16 font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600" role="status">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Loading…
                            </div>
                        </div>

                        {{-- ADMIN tab (moderators + admins only) --}}
                        @if ($player->isModerator() || $player->isAdmin())
                            <div x-show="tab === 'admin'" role="tabpanel" id="pda-panel-admin" aria-labelledby="pda-tab-admin" class="space-y-5 p-4">
                                <p class="font-mono text-[10px] uppercase tracking-[0.3em] text-zinc-600">Admin Console</p>

                                <div class="space-y-3">
                                    <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">Moderation</p>
                                    <p class="text-xs text-zinc-600">Apply a temporary mute for abusive radio traffic.</p>
                                    <form method="POST" action="{{ route('moderation.mutes.store') }}" class="space-y-3 rounded-lg border border-zinc-800 bg-zinc-900/50 p-3">
                                        @csrf
                                        <flux:input name="target_user_id" label="Target user ID" type="number" />
                                        <flux:input name="duration_minutes" label="Duration (minutes)" type="number" value="60" />
                                        <flux:input name="reason" label="Reason" type="text" />
                                        <flux:button type="submit" variant="primary" class="w-full">Apply mute</flux:button>
                                    </form>
                                </div>

                                @if ($player->isAdmin())
                                    <div class="space-y-3">
                                        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">Content Management</p>
                                        <div class="grid grid-cols-2 gap-2">
                                            <a href="{{ route('admin.quests') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Jobs / Quests</a>
                                            <a href="{{ route('admin.city-actions') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">City Actions</a>
                                            <a href="{{ route('admin.items') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Items</a>
                                            <a href="{{ route('admin.enemies') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Enemies</a>
                                            <a href="{{ route('admin.locations') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Locations</a>
                                            <a href="{{ route('admin.travel-routes') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Travel Routes</a>
                                            <a href="{{ route('admin.trouble-types') }}" class="flex items-center justify-center rounded-lg border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs font-medium text-zinc-400 transition-colors hover:border-zinc-700 hover:text-zinc-200">Trouble</a>
                                        </div>
                                    </div>

                                    <div class="space-y-3">
                                        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-700">Role Management</p>
                                        <p class="text-xs text-zinc-600">Admins alone can change another user role. Every change is audited.</p>
                                        <form method="POST" action="{{ route('admin.roles.update') }}" class="space-y-3 rounded-lg border border-zinc-800 bg-zinc-900/50 p-3">
                                            @csrf
                                            <flux:input name="target_user_id" label="Target user ID" type="number" />
                                            <flux:select name="role_key" label="Role">
                                                <option value="user">User</option>
                                                <option value="moderator">Moderator</option>
                                                <option value="admin">Admin</option>
                                            </flux:select>
                                            <flux:button type="submit" variant="primary" class="w-full">Update role</flux:button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endif

                    </div>
                    {{-- end tab content area --}}

                    {{-- Tab navigation bar --}}
                    <nav
                        role="tablist"
                        aria-label="PDA navigation"
                        class="relative z-10 flex shrink-0 overflow-x-auto border-t border-zinc-700 bg-zinc-900 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        @keydown.arrow-right.prevent="const tabs = [...$el.querySelectorAll('[role=tab]')]; const next = tabs[(tabs.indexOf(document.activeElement) + 1) % tabs.length]; next.click(); next.focus()"
                        @keydown.arrow-left.prevent="const tabs = [...$el.querySelectorAll('[role=tab]')]; const previous = tabs[(tabs.indexOf(document.activeElement) - 1 + tabs.length) % tabs.length]; previous.click(); previous.focus()"
                        @keydown.home.prevent="const first = $el.querySelector('[role=tab]'); first.click(); first.focus()"
                        @keydown.end.prevent="const last = [...$el.querySelectorAll('[role=tab]')].pop(); last.click(); last.focus()"
                    >
                        <div class="flex min-w-max w-full">
                            @foreach ($tabs as $key => [$label, $name, $iconPath])
                                <button role="tab" type="button" id="pda-tab-{{ $key }}" aria-controls="pda-panel-{{ $key }}" @click="tab = '{{ $key }}'" :aria-selected="(tab === '{{ $key }}').toString()" :tabindex="tab === '{{ $key }}' ? 0 : -1" class="relative flex flex-1 flex-col items-center gap-0.5 px-1.5 py-2 sm:px-2 font-mono text-[10px] uppercase tracking-wide transition-colors min-h-11 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-emerald-500" :class="tab === '{{ $key }}' ? 'text-emerald-400' : 'text-zinc-500 hover:text-zinc-300'" title="{{ $name }}" data-test="pda-tab-{{ $key }}">
                                    <svg class="h-[14px] w-[14px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}" /></svg>
                                    <span>{{ $label }}</span>
                                    @if ($highlightTab === $key)
                                        {{-- First day: the tab the current step needs --}}
                                        <span class="pointer-events-none absolute inset-0.5 rounded-sm ring-1 ring-amber-300/80 shadow-[0_0_10px_rgba(252,211,77,0.45)]" data-test="pda-tab-highlight-{{ $key }}" aria-hidden="true"></span>
                                        <span class="sr-only">, needed for your first day</span>
                                    @endif
                                    @if (array_key_exists($key, $alerts))
                                        <span x-show="alerts.{{ $key }} > 0" @if ($alerts[$key] === 0) x-cloak @endif aria-hidden="true" class="absolute top-1 right-[22%] size-2 rounded-full bg-red-500 shadow-[0_0_6px_rgba(239,68,68,0.9)]" data-test="pda-tab-alert-{{ $key }}"></span>
                                        <span class="sr-only" x-show="alerts.{{ $key }} > 0" x-text="`, ${alerts.{{ $key }}} new`"></span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </nav>

                </div>
                {{-- end screen --}}

            </div>
            {{-- end screen bezel --}}

            {{-- Device bottom controls (decorative) --}}
            <div class="mt-2.5 flex items-center justify-center gap-3 px-4" aria-hidden="true">
                <div class="h-2 w-14 rounded-full bg-black/30 shadow-inner"></div>
                <div class="flex h-5 w-5 items-center justify-center rounded-full border border-zinc-500/30 bg-black/30 shadow-inner">
                    <div class="h-1.5 w-1.5 rounded-full bg-zinc-700/60"></div>
                </div>
                <div class="h-2 w-14 rounded-full bg-black/30 shadow-inner"></div>
            </div>

        </div>
        {{-- end outer device body --}}

    </div>
    {{-- end PDA device --}}

</div>
{{-- end Alpine wrapper --}}
