<?php

use App\Actions\Game\ManageCrew;
use App\Actions\Game\UseCrewStash;
use App\Models\Crew;
use App\Models\CrewInvite;
use App\Models\CrewStashItem;
use App\Models\CrewStashLog;
use App\Models\InventoryItem;
use App\Models\Item;
use App\Models\User;
use App\Models\UserSkill;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /**
     * The crew on show: the one in the URL, or the survivor's own on /crew (null while they have none).
     */
    public ?Crew $crew = null;

    public string $name = '';

    public string $tag = '';

    public string $inviteName = '';

    public string $withdrawalLimit = '';

    public ?string $status = null;

    public function mount(?Crew $crew = null): void
    {
        $this->crew = $crew ?? $this->player()->crewMembership()->first()?->crew;
        $this->withdrawalLimit = (string) ($this->crew?->withdrawal_limit_per_day ?? '');
    }

    public function rendering($view): void
    {
        $view->title($this->crew === null ? 'Crew' : "[{$this->crew->tag}] {$this->crew->name}");
    }

    #[Computed]
    public function isMember(): bool
    {
        return $this->crew !== null && $this->crew->hasMember($this->player());
    }

    #[Computed]
    public function isLeader(): bool
    {
        return $this->isMember && $this->crew->isLedBy($this->player());
    }

    /**
     * Members, leader first, each with their skills.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        if ($this->crew === null) {
            return collect();
        }

        return $this->crew->members()
            ->with(['skills.skill', ...User::NAMEPLATE_RELATIONS])
            ->orderBy('crew_members.id')
            ->get()
            ->sortByDesc(fn (User $member): bool => $this->crew->isLedBy($member))
            ->values();
    }

    /**
     * The crew's skills added up: for each skill the combined level of every member and the best single level.
     *
     * @return Collection<int, array{name:string, combined:int, best:int}>
     */
    #[Computed]
    public function combinedSkills(): Collection
    {
        return $this->members
            ->flatMap(fn (User $member): Collection => $member->skills)
            ->filter(fn (UserSkill $userSkill): bool => $userSkill->skill !== null)
            ->groupBy(fn (UserSkill $userSkill): string => $userSkill->skill->display_name)
            ->map(fn (Collection $levels, string $name): array => [
                'name' => $name,
                'combined' => (int) $levels->sum('level'),
                'best' => (int) $levels->max('level'),
            ])
            ->sortByDesc('combined')
            ->values();
    }

    #[Computed]
    public function combinedLevel(): int
    {
        return (int) $this->members->sum(fn (User $member): int => (int) $member->skills->sum('level'));
    }

    /**
     * @return Collection<int, CrewInvite>
     */
    #[Computed]
    public function pendingInvites(): Collection
    {
        if (! $this->isLeader) {
            return collect();
        }

        return $this->crew->invites()->with('user:id,name')->latest('id')->get();
    }

    /**
     * Invites waiting for the survivor, shown while they have no crew.
     *
     * @return Collection<int, CrewInvite>
     */
    #[Computed]
    public function myInvites(): Collection
    {
        return $this->player()->crewInvites()->with('crew')->latest('id')->get();
    }

    #[Computed]
    public function stashRestriction(): ?string
    {
        return app(UseCrewStash::class)->restriction($this->player());
    }

    /**
     * @return Collection<int, CrewStashItem>
     */
    #[Computed]
    public function stash(): Collection
    {
        return $this->isMember
            ? $this->crew->stashItems()->with('item')->where('quantity', '>', 0)->get()->sortBy('item.name')->values()
            : collect();
    }

    /**
     * @return Collection<int, CrewStashLog>
     */
    #[Computed]
    public function stashLog(): Collection
    {
        return $this->isMember
            ? $this->crew->stashLogs()->with(['user:id,name', 'item:id,name'])->latest('id')->limit(30)->get()
            : collect();
    }

    /**
     * What the survivor carries that could go into the stash.
     *
     * @return Collection<int, InventoryItem>
     */
    #[Computed]
    public function pack(): Collection
    {
        return $this->player()->inventoryItems()
            ->with('item')
            ->where('quantity', '>', 0)
            ->get()
            ->filter(fn (InventoryItem $inventoryItem): bool => $inventoryItem->item !== null && ! $inventoryItem->item->is_quest_item)
            ->sortBy('item.name')
            ->values();
    }

    #[Computed]
    public function withdrawalsLeftToday(): ?int
    {
        return $this->isMember ? app(UseCrewStash::class)->withdrawalsLeftToday($this->crew, $this->player()) : null;
    }

    public function found(ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($manageCrew): string {
            $this->crew = $manageCrew->create($this->player(), $this->name, $this->tag);
            $this->reset('name', 'tag');

            return "You founded {$this->crew->name} [{$this->crew->tag}].";
        });
    }

    public function invite(ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($manageCrew): string {
            $invite = $manageCrew->invite($this->player(), $this->inviteName);
            $this->reset('inviteName');

            return "Invite sent to {$invite->user->name}.";
        });
    }

    public function withdrawInvite(int $inviteId, ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($inviteId, $manageCrew): string {
            $manageCrew->withdrawInvite($this->player(), CrewInvite::query()->findOrFail($inviteId));

            return 'Invite withdrawn.';
        });
    }

    public function kick(int $userId, ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($userId, $manageCrew): string {
            $member = User::query()->findOrFail($userId);
            $manageCrew->kick($this->player(), $member);

            return "{$member->name} is no longer in the crew.";
        });
    }

    public function handOver(int $userId, ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($userId, $manageCrew): string {
            $member = User::query()->findOrFail($userId);
            $manageCrew->handOver($this->player(), $member);

            return "{$member->name} now leads the crew.";
        });
    }

    public function leave(ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($manageCrew): string {
            $crewName = $this->crew->name;
            $manageCrew->leave($this->player());
            $this->crew = null;

            return "You left {$crewName}.";
        });
    }

    public function saveWithdrawalLimit(ManageCrew $manageCrew): void
    {
        $this->attempt(function () use ($manageCrew): string {
            $limit = trim($this->withdrawalLimit) === '' ? null : (int) $this->withdrawalLimit;
            $manageCrew->setWithdrawalLimit($this->player(), $limit);
            $this->crew->refresh();

            return $limit === null ? 'Members can take as much as they like.' : "Members can take {$limit} items a day.";
        });
    }

    public function deposit(int $itemId, int|string $quantity, UseCrewStash $useCrewStash): void
    {
        $this->attempt(function () use ($itemId, $quantity, $useCrewStash): string {
            $item = Item::query()->findOrFail($itemId);
            $useCrewStash->deposit($this->player(), $item, (int) $quantity);

            return "You put {$quantity}x {$item->name} in the stash.";
        });
    }

    public function withdraw(int $itemId, int|string $quantity, UseCrewStash $useCrewStash): void
    {
        $this->attempt(function () use ($itemId, $quantity, $useCrewStash): string {
            $item = Item::query()->findOrFail($itemId);
            $useCrewStash->withdraw($this->player(), $item, (int) $quantity);

            return "You took {$quantity}x {$item->name} from the stash.";
        });
    }

    /**
     * Run a crew action, showing what happened or why it was refused.
     *
     * @param  callable(): string  $action
     */
    private function attempt(callable $action): void
    {
        $this->resetErrorBag();
        $this->status = null;

        try {
            $this->status = $action();
        } catch (AuthorizationException $exception) {
            $this->addError('crew', $exception->getMessage());
        }

        unset($this->isMember, $this->isLeader, $this->members, $this->combinedSkills, $this->combinedLevel, $this->pendingInvites, $this->myInvites, $this->stash, $this->stashLog, $this->pack, $this->withdrawalsLeftToday);
    }

    private function player(): User
    {
        /** @var User */
        return auth()->user();
    }
};
?>

{{-- A crew's page: members, their skills and the crew's combined stats for anyone; management, the stash and its log for members. --}}
<div class="mx-auto w-full max-w-4xl space-y-6">
    <div aria-live="polite">
        @if ($status)
            <p class="rounded-md border border-emerald-500/40 bg-emerald-950/30 px-4 py-2 text-sm text-emerald-200" data-test="crew-status">{{ $status }}</p>
        @endif
        @error('crew')
            <p class="rounded-md border border-red-500/40 bg-red-950/30 px-4 py-2 text-sm text-red-200" role="alert" data-test="crew-error">{{ $message }}</p>
        @enderror
    </div>

    @if ($crew === null)
        <div>
            <p class="ez-label !text-ez-signal">Crew</p>
            <h1 class="ez-display mt-2 text-5xl text-ez-ink sm:text-6xl">No crew yet</h1>
            <p class="mt-3 text-sm text-ez-muted">Crews of up to {{ config('crews.max_members') }} survivors share a private radio channel and a stash at every trade post.</p>
        </div>

        @if ($this->myInvites->isNotEmpty())
            <div class="ez-panel space-y-3 p-4 sm:p-6" data-test="crew-my-invites">
                <p class="ez-label">Invites</p>
                @foreach ($this->myInvites as $invite)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                        <span class="text-ez-ink"><span class="font-mono text-violet-300">[{{ $invite->crew->tag }}]</span> {{ $invite->crew->name }}</span>
                        <span class="text-xs text-ez-muted">Answer from the Crew tab on your PDA.</span>
                    </div>
                @endforeach
            </div>
        @endif

        <form wire:submit="found" class="ez-panel space-y-4 p-4 sm:p-6" data-test="crew-found-form">
            <p class="ez-label">Found a crew</p>
            <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <flux:input wire:model="name" label="Crew name" maxlength="{{ config('crews.name_max_length') }}" required />
                <flux:input wire:model="tag" label="Tag" maxlength="5" required description="2–5 letters or digits" />
            </div>
            <flux:button type="submit" variant="primary">Found crew</flux:button>
        </form>
    @else
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <p class="ez-label !text-ez-signal">Crew file</p>
                <h1 class="ez-display mt-2 text-5xl text-ez-ink sm:text-6xl" data-test="crew-name"><span class="text-violet-300">[{{ $crew->tag }}]</span> {{ $crew->name }}</h1>
                <p class="mt-3 text-sm text-ez-muted">Founded {{ $crew->created_at->format('F Y') }}</p>
            </div>
            <dl class="grid grid-cols-2 border-y border-zinc-700">
                <div class="flex flex-col-reverse border-r border-zinc-700 py-4 pr-6">
                    <dt class="ez-label mt-2">Survivors</dt>
                    <dd class="ez-numeral text-6xl text-ez-ink" data-test="crew-member-count">{{ $this->members->count() }}<span class="text-2xl text-ez-muted">/{{ config('crews.max_members') }}</span></dd>
                </div>
                <div class="flex flex-col-reverse py-4 pl-6">
                    <dt class="ez-label mt-2">Combined level</dt>
                    <dd class="ez-numeral text-6xl text-ez-signal" data-test="crew-combined-level">{{ $this->combinedLevel }}</dd>
                </div>
            </dl>
        </div>

        <div class="ez-panel p-4 sm:p-6">
            <p class="ez-label">Members</p>
            <ul class="mt-4 space-y-3" data-test="crew-members">
                @foreach ($this->members as $member)
                    @php($topSkills = $member->skills->filter(fn ($userSkill) => $userSkill->skill !== null)->sortByDesc('level')->take(3))
                    <li class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-800 pb-3" data-test="crew-member-{{ $member->id }}">
                        <div class="min-w-0">
                            <a href="{{ route('survivors.show', $member) }}" wire:navigate class="text-ez-ink hover:underline">{{ $member->name }}</a>
                            @if ($crew->isLedBy($member))
                                <span class="ml-1 font-mono text-[10px] uppercase tracking-wider text-amber-300">Leader</span>
                            @endif
                            <p class="text-xs text-ez-muted">
                                Total level {{ $member->skills->sum('level') }}
                                @if ($topSkills->isNotEmpty())
                                    · {{ $topSkills->map(fn ($userSkill) => $userSkill->skill->display_name.' '.$userSkill->level)->join(', ') }}
                                @endif
                            </p>
                        </div>
                        @if ($this->isLeader && ! $crew->isLedBy($member))
                            <div class="flex gap-2">
                                <flux:button size="xs" wire:click="handOver({{ $member->id }})" wire:confirm="Hand the lead of the crew to {{ $member->name }}?">Make leader</flux:button>
                                <flux:button size="xs" variant="danger" wire:click="kick({{ $member->id }})" wire:confirm="Remove {{ $member->name }} from the crew?">Kick</flux:button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="ez-panel p-4 sm:p-6">
            <p class="ez-label">Combined skills</p>
            <div class="mt-4 grid gap-x-6 gap-y-3 sm:grid-cols-2" data-test="crew-combined-skills">
                @foreach ($this->combinedSkills as $skill)
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                        <span class="text-ez-ink">{{ $skill['name'] }} <span class="text-xs text-ez-muted">· best {{ $skill['best'] }}</span></span>
                        <span class="ez-numeral text-2xl text-ez-signal">{{ $skill['combined'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        @if ($this->isMember)
            <div class="ez-panel space-y-4 p-4 sm:p-6" data-test="crew-stash">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <p class="ez-label">Crew stash</p>
                    <p class="text-xs text-ez-muted">
                        @if ($crew->withdrawal_limit_per_day === null)
                            No withdrawal limit
                        @elseif ($this->withdrawalsLeftToday === null)
                            Members may take {{ $crew->withdrawal_limit_per_day }} items a day; the leader is not limited
                        @else
                            You can take {{ $this->withdrawalsLeftToday }} more today (limit {{ $crew->withdrawal_limit_per_day }})
                        @endif
                    </p>
                </div>

                @if ($this->stashRestriction)
                    <p class="text-sm text-amber-200" data-test="crew-stash-restriction">{{ $this->stashRestriction }}</p>
                @endif

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="space-y-2">
                        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-500">In the stash</p>
                        @forelse ($this->stash as $stashItem)
                            <form wire:submit="withdraw({{ $stashItem->item_id }}, $event.target.elements.quantity.value)" class="flex items-center gap-2 border-b border-zinc-800 pb-2" data-test="crew-stash-item-{{ $stashItem->item->key }}">
                                <span class="min-w-0 flex-1 truncate text-sm text-ez-ink">{{ $stashItem->item->name }} <span class="text-ez-muted">×{{ $stashItem->quantity }}</span></span>
                                <label class="sr-only" for="withdraw-{{ $stashItem->id }}">How many {{ $stashItem->item->name }} to take</label>
                                <input id="withdraw-{{ $stashItem->id }}" name="quantity" type="number" min="1" max="{{ $stashItem->quantity }}" value="1" class="w-16 rounded-sm border border-zinc-700 bg-zinc-950 px-2 py-1 text-sm text-ez-ink">
                                <flux:button size="xs" type="submit" :disabled="(bool) $this->stashRestriction">Take</flux:button>
                            </form>
                        @empty
                            <p class="text-sm text-ez-muted">The stash is empty.</p>
                        @endforelse
                    </div>
                    <div class="space-y-2">
                        <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-zinc-500">Your pack</p>
                        @forelse ($this->pack as $inventoryItem)
                            <form wire:submit="deposit({{ $inventoryItem->item_id }}, $event.target.elements.quantity.value)" class="flex items-center gap-2 border-b border-zinc-800 pb-2" data-test="crew-pack-item-{{ $inventoryItem->item->key }}">
                                <span class="min-w-0 flex-1 truncate text-sm text-ez-ink">{{ $inventoryItem->item->name }} <span class="text-ez-muted">×{{ $inventoryItem->quantity }}</span></span>
                                <label class="sr-only" for="deposit-{{ $inventoryItem->id }}">How many {{ $inventoryItem->item->name }} to put in</label>
                                <input id="deposit-{{ $inventoryItem->id }}" name="quantity" type="number" min="1" max="{{ $inventoryItem->quantity }}" value="1" class="w-16 rounded-sm border border-zinc-700 bg-zinc-950 px-2 py-1 text-sm text-ez-ink">
                                <flux:button size="xs" type="submit" :disabled="(bool) $this->stashRestriction">Stash</flux:button>
                            </form>
                        @empty
                            <p class="text-sm text-ez-muted">Your pack is empty.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="ez-panel p-4 sm:p-6">
                <p class="ez-label">Stash log</p>
                <ul class="mt-4 space-y-1.5 text-sm" data-test="crew-stash-log">
                    @forelse ($this->stashLog as $entry)
                        <li class="flex flex-wrap justify-between gap-3 border-b border-zinc-800 pb-1.5">
                            <span class="text-ez-ink">
                                {{ $entry->user?->name ?? 'A former survivor' }}
                                {{ $entry->direction === \App\Models\CrewStashLog::DEPOSIT ? 'put in' : 'took' }}
                                {{ $entry->quantity }}× {{ $entry->item?->name }}
                            </span>
                            <time class="font-mono text-xs text-ez-muted" datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('d M, H:i') }}</time>
                        </li>
                    @empty
                        <li class="text-ez-muted">Nothing has moved yet.</li>
                    @endforelse
                </ul>
            </div>

            @if ($this->isLeader)
                <div class="ez-panel space-y-6 p-4 sm:p-6" data-test="crew-leader-tools">
                    <p class="ez-label">Leader</p>
                    <form wire:submit="invite" class="flex flex-wrap items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <flux:input wire:model="inviteName" label="Invite a survivor by name" required />
                        </div>
                        <flux:button type="submit">Send invite</flux:button>
                    </form>

                    @if ($this->pendingInvites->isNotEmpty())
                        <ul class="space-y-2" data-test="crew-pending-invites">
                            @foreach ($this->pendingInvites as $invite)
                                <li class="flex items-center justify-between gap-3 text-sm text-ez-ink">
                                    <span>{{ $invite->user?->name }} <span class="text-xs text-ez-muted">· waiting</span></span>
                                    <flux:button size="xs" wire:click="withdrawInvite({{ $invite->id }})">Withdraw</flux:button>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <form wire:submit="saveWithdrawalLimit" class="flex flex-wrap items-end gap-3">
                        <div class="w-72">
                            <flux:input wire:model="withdrawalLimit" type="number" min="0" label="Items each member may take a day" description="Leave empty for no limit" />
                        </div>
                        <flux:button type="submit">Save limit</flux:button>
                    </form>
                </div>
            @endif

            <div class="flex justify-end">
                <flux:button variant="danger" wire:click="leave" wire:confirm="{{ $this->members->count() === 1 ? 'You are the last one aboard: leaving disbands the crew. Continue?' : 'Leave the crew? The stash stays with them.' }}">
                    {{ $this->members->count() === 1 ? 'Disband crew' : 'Leave crew' }}
                </flux:button>
            </div>
        @endif
    @endif
</div>
