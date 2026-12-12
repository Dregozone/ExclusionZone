<?php

use App\Models\City;
use App\Models\Country;
use App\Models\User;
use App\Models\UserWork;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.empty')] class extends Component
{
    /**
     * How long the live numbers on the landing page are cached for.
     */
    public const LIVE_STATS_CACHE_SECONDS = 300;

    /**
     * Every city in the world, in gazetteer order, with its country and latitude.
     *
     * @return Collection<int, array{name: string, country: string, latitude: string}>
     */
    #[Computed]
    public function cities(): Collection
    {
        return City::query()
            ->with('country')
            ->join('countries', 'countries.id', '=', 'cities.country_id')
            ->orderBy('countries.country')
            ->orderBy('cities.city')
            ->select('cities.*')
            ->get()
            ->map(fn (City $city): array => [
                'name' => $city->city,
                'country' => $city->country?->country ?? '',
                'latitude' => $city->lat === null
                    ? ''
                    : number_format(abs($city->lat), 2).'° '.($city->lat >= 0 ? 'N' : 'S'),
            ]);
    }

    /**
     * Live numbers for the strip under the hero: cached for a few minutes so the landing page stays cheap.
     *
     * @return array{cities: int, countries: int, active_survivors: int, loops_running: int}
     */
    #[Computed]
    public function liveStats(): array
    {
        return Cache::remember('landing:live-stats', self::LIVE_STATS_CACHE_SECONDS, fn (): array => [
            'cities' => City::query()->count(),
            'countries' => Country::query()->count(),
            'active_survivors' => User::query()->where('last_active_at', '>=', now()->subDay())->count(),
            'loops_running' => UserWork::query()->where('work_type', 'city_action')->count(),
        ]);
    }
};
?>

<div class="text-ez-ink">
    @php
        $stats = $this->liveStats;
    @endphp

    {{-- Top bar --}}
    <header class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-5 sm:px-8">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5 text-ez-signal" wire:navigate>
            <x-app-logo-icon class="size-8" />
            <span class="ez-display text-xl text-ez-ink">Exclusion Zone</span>
        </a>
        <nav class="flex items-center gap-1 text-sm sm:gap-2" aria-label="Site">
            <a href="{{ route('world-map') }}" class="hidden rounded-sm px-3 py-2 text-ez-muted transition hover:text-ez-ink sm:inline-flex" wire:navigate>World Map</a>
            <a href="{{ route('high-scores') }}" class="hidden rounded-sm px-3 py-2 text-ez-muted transition hover:text-ez-ink sm:inline-flex" wire:navigate>High Scores</a>
            <a href="{{ route('manual.index') }}" class="rounded-sm px-3 py-2 text-ez-muted transition hover:text-ez-ink" wire:navigate>Manual</a>
            @auth
                <a href="{{ route('dashboard') }}" class="ez-button !min-h-10 !px-4 !py-2 text-sm">Enter your city menu</a>
            @else
                <a href="{{ route('login') }}" class="rounded-sm px-3 py-2 text-ez-muted transition hover:text-ez-ink">Login</a>
                <a href="{{ route('register') }}" class="ez-button !min-h-10 !px-4 !py-2 text-sm">Register</a>
            @endauth
        </nav>
    </header>

    <main id="main-content">

    {{-- Hero: the place, not the product --}}
    <section class="relative mx-auto max-w-7xl px-4 pt-10 pb-16 sm:px-8 lg:pt-20">
        <div class="grid items-end gap-10 lg:grid-cols-[1.35fr_0.65fr]">
            <div>
                <p class="ez-label !text-ez-signal">51.3890° N · 30.0990° E · Text-based survival MMO</p>
                <h1 class="ez-display mt-4 text-[clamp(4rem,13vw,11rem)] text-ez-ink">Exclusion Zone</h1>
                <p class="mt-6 max-w-2xl text-lg leading-8 text-ez-muted sm:text-xl">
                    Build a survivor in a fractured world of irradiated ruins, fortified hubs, black markets and long scavenging runs.
                    One click is one move or one action, so it's quick to learn and hard to put down.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="ez-button">Enter your city menu</a>
                    @else
                        <a href="{{ route('register') }}" class="ez-button">Enter the Zone</a>
                        <a href="{{ route('login') }}" class="ez-button ez-button-ghost">I already have a survivor</a>
                    @endauth
                    <a href="{{ route('world-map') }}" class="ez-button ez-button-ghost !border-zinc-600 !text-ez-ink" wire:navigate>See the map</a>
                    <a href="{{ route('manual.guide', 'getting-started') }}" class="ez-button ez-button-ghost !border-zinc-600 !text-ez-ink" wire:navigate>How to play</a>
                </div>
            </div>

            <aside class="ez-panel ez-scanlines p-5" aria-label="Field report">
                <div class="flex items-center justify-between gap-3">
                    <p class="ez-label !text-amber-400">Field report · Channel 7</p>
                    <span class="relative flex size-2 text-ez-phosphor" aria-hidden="true"><span class="ez-ping absolute inset-0 rounded-full"></span><span class="relative size-2 rounded-full bg-current"></span></span>
                </div>
                <div class="mt-4 space-y-3 text-sm leading-6">
                    <p class="ez-phosphor">&gt; Kyiv sectors are holding. Pripyat is still glowing. Detroit factories are full of broken steel and armed scavengers.</p>
                    <p class="ez-phosphor">&gt; Tokyo tech ruins keep producing parts. Manaus pays well if you can survive the jungle edge.</p>
                    <p class="ez-phosphor ez-cursor">&gt; Premium backers get style, not strength. Nobody buys victory in the Zone.</p>
                </div>
            </aside>
        </div>
    </section>

    {{-- Live strip: what the Zone is doing right now --}}
    <section class="mx-auto max-w-7xl px-4 pb-6 sm:px-8" aria-label="The Zone right now">
        <div class="ez-panel flex flex-wrap items-center gap-x-8 gap-y-3 px-5 py-4 text-sm">
            <div class="flex items-center gap-2">
                <span class="relative flex size-2 text-ez-phosphor" aria-hidden="true"><span class="ez-ping absolute inset-0 rounded-full"></span><span class="relative size-2 rounded-full bg-current"></span></span>
                <p class="ez-label !text-ez-phosphor">Live</p>
            </div>
            <dl class="contents">
                <div class="flex items-baseline gap-2" data-test="live-active-survivors">
                    <dt class="order-2 text-ez-muted">{{ Str::plural('survivor', $stats['active_survivors']) }} active in the last 24 hours</dt>
                    <dd class="order-1 font-mono text-lg text-ez-ink">{{ number_format($stats['active_survivors']) }}</dd>
                </div>
                <div class="flex items-baseline gap-2" data-test="live-cities">
                    <dt class="order-2 text-ez-muted">{{ Str::plural('city', $stats['cities']) }} to work in</dt>
                    <dd class="order-1 font-mono text-lg text-ez-ink">{{ number_format($stats['cities']) }}</dd>
                </div>
                <div class="flex items-baseline gap-2" data-test="live-loops-running">
                    <dt class="order-2 text-ez-muted">{{ Str::plural('work loop', $stats['loops_running']) }} running right now</dt>
                    <dd class="order-1 font-mono text-lg text-ez-ink">{{ number_format($stats['loops_running']) }}</dd>
                </div>
            </dl>
        </div>
    </section>

    {{-- Numerals: the Zone in four figures --}}
    <section class="border-y border-zinc-700 bg-ez-ground/60 backdrop-blur-sm">
        <dl class="mx-auto grid max-w-7xl grid-cols-2 lg:grid-cols-4">
            @foreach ([
                [$stats['cities'], 'Cities', 'Each with its own actions, weather and trouble.'],
                [$stats['countries'], 'Countries', 'From the Ukrainian ruins to the Brazilian jungle and the Scandinavian north.'],
                ['1', 'Click per move', 'Every action and every journey is a single decision.'],
                ['0', 'Pay-to-win', 'Premium is cosmetic. Nobody buys strength.'],
            ] as [$figure, $label, $detail])
                <div @class(['flex flex-col border-zinc-700 px-4 py-8 sm:px-8', 'border-r' => ! $loop->last, 'max-lg:border-b' => $loop->index < 2, 'max-lg:border-r-0' => $loop->index === 1])>
                    <dt class="ez-label order-2 mt-3 !text-ez-signal">{{ $label }}</dt>
                    <dd class="ez-numeral order-1 text-[clamp(5rem,12vw,9rem)] text-ez-ink">{{ $figure }}</dd>
                    <dd class="order-3 mt-2 max-w-[26ch] text-sm text-ez-muted">{{ $detail }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- How it plays: the work loop --}}
    <section class="mx-auto max-w-7xl px-4 pt-20 pb-20 sm:px-8" aria-labelledby="how-it-plays">
        <p class="ez-label">How it plays</p>
        <h2 id="how-it-plays" class="ez-display mt-2 text-5xl text-ez-ink sm:text-6xl">Pick a job. Walk away. Come back richer.</h2>

        <div class="mt-10 grid items-start gap-8 lg:grid-cols-[0.9fr_1.1fr]">
            <ol class="space-y-5">
                @foreach ([
                    ['Pick an action', 'Fish the harbour, scavenge the ruins, cook, craft or hunt. Every city has its own work, and your skills decide what you can try.'],
                    ['A timer runs while you are away', 'Each cycle takes a few minutes and repeats on its own for up to eight hours. Close the tab; the Zone keeps working.'],
                    ['Come back to XP and loot', 'Every finished cycle pays out skill XP and items. Eat, gear up, sell at the bazaar, then travel somewhere more dangerous.'],
                ] as [$step, $copy])
                    <li class="flex gap-4">
                        <span class="ez-numeral flex size-10 shrink-0 items-center justify-center rounded-sm border border-zinc-600 text-xl text-ez-signal">{{ $loop->iteration }}</span>
                        <div>
                            <h3 class="text-lg font-semibold text-ez-ink">{{ $step }}</h3>
                            <p class="mt-1 text-sm leading-7 text-ez-muted">{{ $copy }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>

            {{-- A work cycle finishing, on a loop. Reduced motion shows the payout without the animation. --}}
            <figure class="ez-panel ez-scanlines p-5" aria-label="A work cycle finishing">
                <div class="flex items-center justify-between gap-3">
                    <p class="ez-label !text-ez-signal">Harbour fishing · Gdansk</p>
                    <p class="font-mono text-xs text-zinc-500">Cycle 3 of 96</p>
                </div>
                <div class="mt-4 h-3 overflow-hidden rounded-sm border border-zinc-700 bg-zinc-900" aria-hidden="true">
                    <div class="ez-cycle-fill h-full bg-ez-signal"></div>
                </div>
                <div class="ez-cycle-reward mt-4 rounded-sm border border-ez-safe/40 bg-ez-safe/10 p-3 text-sm">
                    <p class="font-semibold text-ez-safe">Cycle complete</p>
                    <p class="mt-1 text-ez-ink">+14 Fishing XP · 2× Raw herring · 1× Rusted hook</p>
                </div>
                <figcaption class="mt-4 text-xs text-ez-muted">Every cycle settles on its own while you are offline.</figcaption>
            </figure>
        </div>

        <div class="mt-12 grid gap-5 md:grid-cols-3">
            @foreach ([
                ['landing-city-menu.jpg', 'The city menu', 'Your city, its work, its weather and its trouble, all on one screen.'],
                ['landing-pda.jpg', 'The PDA', 'Pack, gear, skills, quests, bazaar, trade and radio, always at hand.'],
                ['landing-world-map.jpg', 'The world map', 'Linked cities across the continents, and the roads between them. Plan the next run.'],
            ] as [$image, $caption, $detail])
                <figure class="ez-card overflow-hidden">
                    <img src="{{ asset('images/landing/'.$image) }}" alt="{{ $caption }} screenshot" loading="lazy" class="aspect-[16/10] w-full object-cover object-top" width="1200" height="750">
                    <figcaption class="p-4">
                        <p class="font-semibold text-ez-ink">{{ $caption }}</p>
                        <p class="mt-1 text-sm text-ez-muted">{{ $detail }}</p>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </section>

    {{-- Gazetteer of cities --}}
    <section class="mx-auto max-w-7xl px-4 py-20 sm:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="ez-label">Gazetteer</p>
                <h2 class="ez-display mt-2 text-5xl text-ez-ink sm:text-6xl">{{ $stats['cities'] }} places left standing</h2>
            </div>
            <a href="{{ route('world-map') }}" class="ez-label !text-ez-signal hover:underline" wire:navigate>Open the world map →</a>
        </div>
        <ol class="mt-10 grid gap-px overflow-hidden rounded-sm border border-zinc-700 bg-zinc-700 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($this->cities as ['name' => $name, 'country' => $country, 'latitude' => $latitude])
                <li class="group bg-ez-ground/90 p-5 transition hover:bg-zinc-800">
                    <p class="font-mono text-[11px] text-zinc-500">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}@if ($latitude) · {{ $latitude }}@endif</p>
                    <p class="ez-display mt-2 text-3xl text-ez-ink group-hover:text-ez-signal">{{ $name }}</p>
                    <p class="mt-1 text-sm text-ez-muted">{{ $country }}</p>
                </li>
            @endforeach
            {{-- Blank cells so the last row of the grid isn't left with a gap --}}
            @php($cityCount = $this->cities->count())
            @for ($filler = 0; $filler < (4 - $cityCount % 4) % 4; $filler++)
                <li aria-hidden="true" @class(['bg-ez-ground/90', 'hidden sm:block' => $filler < $cityCount % 2, 'hidden lg:block' => $filler >= $cityCount % 2])></li>
            @endfor
        </ol>
    </section>

    {{-- What else is out there --}}
    <section class="mx-auto max-w-7xl px-4 pb-20 sm:px-8">
        <div class="grid gap-5 lg:grid-cols-3">
            @foreach ([
                ['Survive the place you are in', 'Every city has its own work, enemies, weather and food. Hunger and fatigue slow your timers, and radiation and fights wear down your health.'],
                ['Cross the map one decision at a time', 'Travel between linked cities. Trouble waits at the edge of some: fight, pay your way in, or run.'],
                ['Talk, trade and team up', 'Radio chat, a trade board at every post, quests from field contacts, and a leaderboard for every skill.'],
            ] as [$heading, $copy])
                <div class="ez-card ez-pin p-6 pt-7">
                    <h3 class="text-xl font-semibold text-ez-ink">{{ $heading }}</h3>
                    <p class="mt-3 text-sm leading-7 text-ez-muted">{{ $copy }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Calls to action --}}
    <section class="mx-auto max-w-7xl px-4 pb-20 sm:px-8">
        <div class="ez-panel flex flex-col items-start gap-5 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div>
                <h2 class="ez-display text-4xl text-ez-ink">Your survivor is waiting.</h2>
                <p class="mt-2 max-w-xl text-sm text-ez-muted">Free to play. Start a work loop in your first minute, and read the manual whenever you want the details.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <a href="{{ route('dashboard') }}" class="ez-button">Enter your city menu</a>
                @else
                    <a href="{{ route('register') }}" class="ez-button">Register</a>
                @endauth
                <a href="{{ route('manual.guide', 'getting-started') }}" class="ez-button ez-button-ghost !border-zinc-600 !text-ez-ink" wire:navigate>Read the Survivor's Manual</a>
            </div>
        </div>
    </section>

    </main>

    <footer class="border-t border-zinc-700">
        <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-8 text-sm text-ez-muted sm:flex-row sm:justify-between sm:px-8">
            <p>&copy; {{ date('Y') }} Exclusion Zone.</p>
            <p>A fictional post-nuclear game about survival, atmosphere and fair progression.</p>
        </div>
    </footer>
</div>
