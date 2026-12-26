<?php

use App\Actions\Game\BuildLeaderboards;
use App\Models\City;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Player High Scores')] class extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    /**
     * Which board is showing: skills (top player per skill), total (total level), weekly (XP this week), city or duels (the duel ladder).
     */
    #[Url]
    public string $board = 'skills';

    /**
     * The skill the weekly board is for; null for every skill.
     */
    #[Url]
    public ?int $skill = null;

    #[Url]
    public ?int $city = null;

    public function mount(): void
    {
        if (! in_array($this->board, ['skills', 'total', 'weekly', 'city', 'duels'], true)) {
            $this->board = 'skills';
        }

        $this->city ??= auth()->user()?->location?->city_id ?? City::query()->orderBy('city')->value('id');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['board', 'skill', 'city'], true)) {
            $this->resetPage();
        }
    }

    /**
     * The chosen ranked board (not the per-skill table).
     */
    private function rankedBoard(): ?Builder
    {
        $leaderboards = app(BuildLeaderboards::class);

        return match ($this->board) {
            'total' => $leaderboards->totalLevel(),
            'weekly' => $leaderboards->weeklyXp($this->skill),
            'city' => $this->city === null ? null : $leaderboards->city($this->city),
            'duels' => $leaderboards->duels(),
            default => null,
        };
    }

    #[Computed]
    public function rows(): ?LengthAwarePaginator
    {
        $board = $this->rankedBoard();

        return $board === null ? null : app(BuildLeaderboards::class)->ranked($board)->paginate(self::PER_PAGE);
    }

    /**
     * Where the signed-in survivor stands on the chosen board.
     */
    #[Computed]
    public function myRank(): ?int
    {
        $board = $this->rankedBoard();
        $userId = auth()->id();

        return $board === null || $userId === null ? null : app(BuildLeaderboards::class)->rankOf($board, $userId);
    }

    /**
     * @return Collection<int, Skill>
     */
    #[Computed]
    public function skills(): Collection
    {
        return Skill::query()->orderBy('display_name')->get(['id', 'display_name']);
    }

    /**
     * @return Collection<int, City>
     */
    #[Computed]
    public function cities(): Collection
    {
        return City::query()->orderBy('city')->get(['id', 'city']);
    }

    #[Computed]
    public function leaderboard(): Collection
    {
        return DB::table('skills')
            ->select([
                'skills.id',
                'skills.key',
                'skills.display_name',
                'skills.description',
                'top.level',
                'top.xp',
                'users.name as player_name',
                'users.id as player_id',
            ])
            ->leftJoinSub(
                DB::table('user_skills as us')
                    ->select(['us.skill_id', 'us.user_id', 'us.level', 'us.xp'])
                    ->whereRaw('us.id = (SELECT id FROM user_skills WHERE skill_id = us.skill_id ORDER BY level DESC, xp DESC LIMIT 1)'),
                'top',
                'skills.id',
                'top.skill_id'
            )
            ->leftJoin('users', 'users.id', '=', 'top.user_id')
            ->whereNull('skills.deleted_at')
            ->orderBy('skills.display_name')
            ->get();
    }

    /**
     * The top players, keyed by id, with what their names need to show premium flair.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function topPlayers(): Collection
    {
        return User::query()
            ->with(User::NAMEPLATE_RELATIONS)
            ->whereKey($this->leaderboard->pluck('player_id')->filter()->unique())
            ->get(['id', 'name', 'role_id', 'premium_active'])
            ->keyBy('id');
    }
};
?>

<div class="mx-auto w-full max-w-6xl">
    @php($ranked = $this->leaderboard->whereNotNull('level'))
    <div class="mb-8 grid gap-6 lg:grid-cols-[1.2fr_0.8fr] lg:items-end">
        <div>
            <p class="ez-label !text-ez-signal">Leaderboard · every skill in the zone</p>
            <flux:heading size="xl" class="ez-display mt-2 !text-5xl !font-normal sm:!text-7xl">High Scores</flux:heading>
            <flux:text class="mt-3 max-w-xl">The best survivors across the Zone: per skill, by total level, by XP gained this week, in each city, and on the duel ladder.</flux:text>
        </div>
        <dl class="grid grid-cols-2 border-y border-zinc-700">
            <div class="border-r border-zinc-700 py-4 pr-4">
                <dd class="ez-numeral text-7xl text-ez-ink">{{ $this->leaderboard->count() }}</dd>
                <dt class="ez-label mt-2">Skills tracked</dt>
            </div>
            <div class="py-4 pl-4">
                <dd class="ez-numeral text-7xl text-ez-signal">{{ $ranked->max('level') ?? '—' }}</dd>
                <dt class="ez-label mt-2">Highest level</dt>
            </div>
        </dl>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2" role="tablist" aria-label="Leaderboards">
        @foreach (['skills' => 'Per skill', 'total' => 'Total level', 'weekly' => 'This week', 'city' => 'By city', 'duels' => 'Duels'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('board', '{{ $key }}')" aria-selected="{{ $board === $key ? 'true' : 'false' }}" @class([
                'rounded-sm border px-3 py-1.5 font-mono text-xs uppercase tracking-wider transition',
                'border-ez-signal bg-ez-signal/10 text-ez-signal' => $board === $key,
                'border-zinc-700 text-ez-muted hover:text-ez-ink' => $board !== $key,
            ]) data-test="board-{{ $key }}">{{ $label }}</button>
        @endforeach

        @if ($board === 'weekly')
            <flux:select wire:model.live="skill" class="ml-auto max-w-52" aria-label="Skill">
                <flux:select.option value="">All skills</flux:select.option>
                @foreach ($this->skills as $skillOption)
                    <flux:select.option :value="$skillOption->id">{{ $skillOption->display_name }}</flux:select.option>
                @endforeach
            </flux:select>
        @elseif ($board === 'city')
            <flux:select wire:model.live="city" class="ml-auto max-w-52" aria-label="City">
                @foreach ($this->cities as $cityOption)
                    <flux:select.option :value="$cityOption->id">{{ $cityOption->city }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    @if ($board !== 'skills')
        @php($rows = $this->rows)
        @php($scoreLabel = ['weekly' => 'XP this week', 'duels' => 'Duel rating'][$board] ?? 'Total level')
        @auth
            <p class="mb-3 font-mono text-xs text-ez-muted" data-test="my-rank">
                @if ($this->myRank)
                    Your rank: <span class="text-ez-signal">#{{ number_format($this->myRank) }}</span>
                @else
                    You aren't on this board yet.
                @endif
            </p>
        @endauth
        <div class="ez-panel overflow-hidden px-2 sm:px-4">
            <flux:table :paginate="$rows">
                <flux:table.columns>
                    <flux:table.column>Rank</flux:table.column>
                    <flux:table.column>Survivor</flux:table.column>
                    <flux:table.column align="end">{{ $scoreLabel }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($rows ?? [] as $row)
                        @php($isMe = (int) $row->user_id === auth()->id())
                        <flux:table.row :key="$board.'-'.$row->user_id" @class(['bg-ez-signal/10' => $isMe]) :data-test="$isMe ? 'my-row' : null">
                            <flux:table.cell><span class="font-mono tabular-nums">#{{ ($rows->currentPage() - 1) * $rows->perPage() + $loop->iteration }}</span></flux:table.cell>
                            <flux:table.cell>
                                <a href="{{ route('survivors.show', $row->user_id) }}" class="font-medium hover:underline" wire:navigate>{{ $row->name }}</a>
                                @if ($row->display_title)
                                    <span class="ml-1 text-xs text-amber-300/90" data-test="high-score-title">{{ $row->display_title }}</span>
                                @endif
                                @if ($isMe)
                                    <span class="ml-1 font-mono text-[10px] uppercase text-ez-signal">You</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-right"><span class="font-mono tabular-nums text-ez-ink">{{ number_format($row->score) }}</span></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="3"><span class="text-zinc-500">{{ ['weekly' => 'No XP gained this week yet.', 'duels' => 'No rated duels fought yet.'][$board] ?? 'Nobody here yet.' }}</span></flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @else
    <div class="ez-panel overflow-hidden px-2 sm:px-4">
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Skill</flux:table.column>
            <flux:table.column>Top Player</flux:table.column>
            <flux:table.column>Level</flux:table.column>
            <flux:table.column align="end">XP</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($this->leaderboard as $row)
                <flux:table.row :key="$row->id">
                    <flux:table.cell class="flex items-center gap-3">
                        <div>
                            <p class="font-medium">{{ $row->display_name }}</p>
                            <p class="max-w-xs truncate text-xs text-zinc-400">{{ $row->description }}</p>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if ($row->player_name)
                            <a href="{{ route('survivors.show', $row->player_id) }}" class="hover:underline" wire:navigate><x-survivor-name :user="$this->topPlayers->get($row->player_id)" :fallback="$row->player_name" /></a>
                        @else
                            <span class="italic text-zinc-500">—</span>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        @if ($row->level !== null)
                            <span class="ez-numeral text-3xl text-ez-signal">{{ $row->level }}</span>
                        @else
                            <span class="text-zinc-500">—</span>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="text-right">
                        @if ($row->xp !== null)
                            <span class="font-mono tabular-nums text-ez-ink">{{ number_format($row->xp) }}</span>
                        @else
                            <span class="text-zinc-500">—</span>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
    </div>
    @endif
</div>
