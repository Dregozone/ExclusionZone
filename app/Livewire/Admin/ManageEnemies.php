<?php

namespace App\Livewire\Admin;

use App\Actions\Game\FightBossContract;
use App\Models\BossContract;
use App\Models\City;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\Skill;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Manage Enemies')]
class ManageEnemies extends Component
{
    public const MAX_HEALTH = 1000;

    /**
     * Bosses share one health pool between every survivor fighting them, so they can have far more.
     */
    public const MAX_BOSS_HEALTH = 50000;

    public bool $showForm = false;

    public bool $showTrashed = false;

    public ?int $editingId = null;

    // Form fields
    public ?int $city_id = null;

    public string $key = '';

    public string $name = '';

    public string $description = '';

    public string $skill_key = 'combat_melee';

    public int $level = 1;

    public int $health = 20;

    public int $min_damage = 2;

    public int $max_damage = 5;

    public int $accuracy = 60;

    public int $defence = 0;

    public int $xp_reward = 10;

    public bool $is_boss = false;

    /**
     * @var array<int, array{item_key: string, chance_percent: int, quantity: int}>
     */
    public array $loot = [];

    /**
     * A boss's rare drops, rolled once for every survivor who hurt it.
     *
     * @var array<int, array{item_key: string, chance_percent: int, quantity: int}>
     */
    public array $rare_loot = [];

    /**
     * How many hours a contract opened from this page lasts.
     */
    public int $contract_hours = 24;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function enemies(): Collection
    {
        $query = Enemy::query()
            ->with('city:id,city')
            ->orderBy('name');

        if ($this->showTrashed) {
            $query->withTrashed();
        }

        return $query->get(['id', 'city_id', 'key', 'name', 'skill_key', 'level', 'health', 'min_damage', 'max_damage', 'accuracy', 'defence', 'xp_reward', 'is_boss', 'deleted_at']);
    }

    /**
     * Open combat contracts, keyed by boss id.
     *
     * @return Collection<int, BossContract>
     */
    #[Computed]
    public function openContracts(): Collection
    {
        return BossContract::query()->activeAt()->get()->keyBy('enemy_id');
    }

    #[Computed]
    public function cities(): Collection
    {
        return City::query()->orderBy('city')->get(['id', 'city']);
    }

    #[Computed]
    public function combatSkills(): Collection
    {
        return Skill::query()->whereIn('key', Enemy::COMBAT_SKILLS)->orderBy('display_name')->get(['id', 'key', 'display_name']);
    }

    #[Computed]
    public function items(): Collection
    {
        return Item::query()->orderBy('name')->get(['id', 'key', 'name']);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $enemy = Enemy::query()->findOrFail($id);

        $this->editingId = $id;
        $this->city_id = $enemy->city_id;
        $this->key = $enemy->key;
        $this->name = $enemy->name;
        $this->description = $enemy->description;
        $this->skill_key = $enemy->skill_key;
        $this->level = $enemy->level;
        $this->health = $enemy->health;
        $this->min_damage = $enemy->min_damage;
        $this->max_damage = $enemy->max_damage;
        $this->accuracy = $enemy->accuracy;
        $this->defence = $enemy->defence;
        $this->xp_reward = $enemy->xp_reward;
        $this->is_boss = $enemy->is_boss;
        $this->loot = $enemy->lootTable();
        $this->rare_loot = $enemy->rareLootTable();
        $this->showForm = true;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'key' => ['required', 'string', 'max:100', Rule::unique('enemies', 'key')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:1000'],
            'skill_key' => ['required', Rule::in(Enemy::COMBAT_SKILLS)],
            'level' => ['required', 'integer', 'min:1', 'max:99'],
            'health' => ['required', 'integer', 'min:1', 'max:'.($this->is_boss ? self::MAX_BOSS_HEALTH : self::MAX_HEALTH)],
            'min_damage' => ['required', 'integer', 'min:0', 'max:100'],
            'max_damage' => ['required', 'integer', 'gte:min_damage', 'max:100'],
            'accuracy' => ['required', 'integer', 'min:0', 'max:100'],
            'defence' => ['required', 'integer', 'min:0', 'max:100'],
            'xp_reward' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_boss' => ['boolean'],
            'loot' => ['array'],
            'loot.*.item_key' => ['required', 'string', 'distinct', 'exists:items,key'],
            'loot.*.chance_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'loot.*.quantity' => ['required', 'integer', 'min:1'],
            'rare_loot' => ['array'],
            'rare_loot.*.item_key' => ['required', 'string', 'distinct', 'exists:items,key'],
            'rare_loot.*.chance_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'rare_loot.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $lootTable = fn (array $entries): array => array_map(fn (array $entry): array => [
            'item_key' => $entry['item_key'],
            'chance_percent' => (int) $entry['chance_percent'],
            'quantity' => (int) $entry['quantity'],
        ], array_values($entries));

        $data = [
            ...collect($validated)->except(['loot', 'rare_loot'])->all(),
            'loot' => $lootTable($validated['loot'] ?? []),
            'rare_loot' => $validated['is_boss'] ? $lootTable($validated['rare_loot'] ?? []) : null,
        ];

        if ($this->editingId !== null) {
            Enemy::query()->findOrFail($this->editingId)->update($data);
            Flux::toast(variant: 'success', text: __('Enemy updated.'));
        } else {
            Enemy::query()->create($data);
            Flux::toast(variant: 'success', text: __('Enemy created.'));
        }

        $this->showForm = false;
        $this->resetForm();
        unset($this->enemies);
    }

    public function addLoot(): void
    {
        $this->loot[] = ['item_key' => '', 'chance_percent' => 50, 'quantity' => 1];
    }

    public function removeLoot(int $index): void
    {
        array_splice($this->loot, $index, 1);
    }

    public function addRareLoot(): void
    {
        $this->rare_loot[] = ['item_key' => '', 'chance_percent' => 5, 'quantity' => 1];
    }

    public function removeRareLoot(int $index): void
    {
        array_splice($this->rare_loot, $index, 1);
    }

    /**
     * Put the boss in its city now, with a contract lasting the chosen number of hours.
     */
    public function openContract(int $id, FightBossContract $fightBossContract): void
    {
        $this->validateOnly('contract_hours', ['contract_hours' => ['required', 'integer', 'min:1', 'max:168']]);

        try {
            $contract = $fightBossContract->open(Enemy::query()->findOrFail($id), $this->contract_hours, auth()->user());
        } catch (InvalidArgumentException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __('Contract open on the :boss until :time.', ['boss' => $contract->enemy->name, 'time' => $contract->ends_at->format('D H:i')]));
        unset($this->openContracts);
    }

    /**
     * End an open contract now, with nobody paid.
     */
    public function closeContract(int $contractId, FightBossContract $fightBossContract): void
    {
        $fightBossContract->close(BossContract::query()->findOrFail($contractId));
        Flux::toast(variant: 'success', text: __('Contract closed.'));
        unset($this->openContracts);
    }

    public function delete(int $id): void
    {
        Enemy::query()->findOrFail($id)->delete();
        Flux::toast(variant: 'success', text: __('Enemy deleted.'));
        unset($this->enemies);
    }

    public function restore(int $id): void
    {
        Enemy::withTrashed()->findOrFail($id)->restore();
        Flux::toast(variant: 'success', text: __('Enemy restored.'));
        unset($this->enemies);
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->city_id = null;
        $this->key = '';
        $this->name = '';
        $this->description = '';
        $this->skill_key = 'combat_melee';
        $this->level = 1;
        $this->health = 20;
        $this->min_damage = 2;
        $this->max_damage = 5;
        $this->accuracy = 60;
        $this->defence = 0;
        $this->xp_reward = 10;
        $this->is_boss = false;
        $this->loot = [];
        $this->rare_loot = [];
        $this->resetValidation();
    }
}
