<?php

use App\Actions\Game\BuildLeaderboards;
use App\Models\User;
use App\Models\UserSkill;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public User $user;

    public function mount(User $user): void
    {
        $this->user = $user->load(['skills.skill', 'location.city.country', 'crewMembership.crew:id,name,tag']);
    }

    public function rendering($view): void
    {
        $view->title($this->user->name);
    }

    /**
     * @return Collection<int, UserSkill>
     */
    #[Computed]
    public function skills(): Collection
    {
        return $this->user->skills
            ->filter(fn (UserSkill $userSkill): bool => $userSkill->skill !== null)
            ->sortBy([['level', 'desc'], fn (UserSkill $a, UserSkill $b): int => strcmp($a->skill->display_name, $b->skill->display_name)])
            ->values();
    }

    #[Computed]
    public function totalLevel(): int
    {
        return (int) $this->user->skills->sum('level');
    }

    #[Computed]
    public function totalLevelRank(): ?int
    {
        $leaderboards = app(BuildLeaderboards::class);

        return $leaderboards->rankOf($leaderboards->totalLevel(), $this->user->id);
    }
};
?>

{{-- A survivor's public card. Never shows their email or anything private; their city only if they chose to share it. --}}
<div class="mx-auto w-full max-w-4xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-6">
        <div>
            <p class="ez-label !text-ez-signal">Survivor file</p>
            <h1 class="ez-display mt-2 text-5xl text-ez-ink sm:text-7xl" data-test="profile-name">{{ $user->name }}</h1>
            <p class="mt-3 text-sm text-ez-muted">
                In the Zone since {{ $user->created_at->format('F Y') }}
                @if ($profileCrew = $user->crewMembership?->crew)
                    · <a href="{{ route('crews.show', $profileCrew) }}" wire:navigate class="text-violet-300 hover:underline" data-test="profile-crew">[{{ $profileCrew->tag }}] {{ $profileCrew->name }}</a>
                @endif
                @if ($user->show_city_on_profile && $user->location?->city)
                    · <span data-test="profile-city">now in {{ $user->location->city->city }}, {{ $user->location->city->country?->country }}</span>
                @endif
            </p>
        </div>
        <dl class="grid grid-cols-2 border-y border-zinc-700">
            <div class="border-r border-zinc-700 py-4 pr-6">
                <dd class="ez-numeral text-6xl text-ez-ink" data-test="profile-total-level">{{ $this->totalLevel }}</dd>
                <dt class="ez-label mt-2">Total level</dt>
            </div>
            <div class="py-4 pl-6">
                <dd class="ez-numeral text-6xl text-ez-signal">{{ $this->totalLevelRank ? '#'.$this->totalLevelRank : '—' }}</dd>
                <dt class="ez-label mt-2">Rank</dt>
            </div>
        </dl>
    </div>

    <div class="ez-panel p-4 sm:p-6">
        <p class="ez-label">Skills</p>
        <div class="mt-4 grid gap-x-6 gap-y-3 sm:grid-cols-2">
            @foreach ($this->skills as $userSkill)
                <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                    <span class="text-ez-ink">{{ $userSkill->skill->display_name }}</span>
                    <span class="ez-numeral text-2xl text-ez-signal">{{ $userSkill->level }}</span>
                </div>
            @endforeach
        </div>
    </div>

    @if ($user->isOnDuelLadder())
        <div class="ez-panel flex flex-wrap items-center justify-between gap-3 p-4 sm:p-6" data-test="profile-duels">
            <div>
                <p class="ez-label">Duels</p>
                <p class="mt-1 text-sm text-ez-muted">{{ $user->duels_won }} won · {{ $user->duels_lost }} lost · {{ $user->duels_drawn }} drawn</p>
            </div>
            <a href="{{ route('high-scores', ['board' => 'duels']) }}" class="text-right hover:underline" wire:navigate>
                <span class="ez-numeral text-4xl text-ez-signal">{{ number_format($user->duel_rating) }}</span>
                <span class="ez-label block">Rating</span>
            </a>
        </div>
    @endif

    <a href="{{ route('high-scores', ['board' => 'total']) }}" class="ez-label !text-ez-signal hover:underline" wire:navigate>See the total level leaderboard →</a>
</div>
