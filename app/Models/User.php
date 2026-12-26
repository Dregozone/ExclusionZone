<?php

namespace App\Models;

use App\Actions\Game\ManageCrew;
use App\ScripSource;
use App\SupporterPlan;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'role_id', 'premium_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'stripe_id', 'pm_type', 'pm_last_four'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * What Cashier and Stripe call a supporter membership.
     */
    public const SUPPORTER_SUBSCRIPTION = 'supporter';

    /**
     * New survivors start at full health, open to duels, with the duel ladder's starting rating.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'health' => 100,
        'accepts_duels' => true,
        'duel_rating' => 1000,
        'duels_won' => 0,
        'duels_lost' => 0,
        'duels_drawn' => 0,
        'free_support_months' => 0,
    ];

    protected static function booted(): void
    {
        static::created(function (self $user): void {
            $user->initializeGameProfile();
            $user->recordStartingScrip();
        });

        static::deleting(function (self $user): void {
            app(ManageCrew::class)->departOnAccountDeletion($user);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'premium_active' => 'bool',
            'premium_until' => 'datetime',
            'lifetime_supporter_at' => 'datetime',
            'last_active_at' => 'datetime',
            'health' => 'integer',
            'hunger' => 'float',
            'fatigue' => 'float',
            'rested_at' => 'datetime',
            'recovering_until' => 'datetime',
            'scrip' => 'integer',
            'first_cycle_boost_pending' => 'boolean',
            'first_win_pending' => 'boolean',
            'show_city_on_profile' => 'boolean',
            'contract_streak' => 'integer',
            'contract_streak_date' => 'date',
            'radio_seen_message_id' => 'integer',
            'trades_seen_at' => 'datetime',
            'contracts_seen_keys' => 'array',
            'achievements_seen_at' => 'datetime',
            'bazaar_scrip_earned' => 'integer',
            'accepts_duels' => 'boolean',
            'duel_rating' => 'integer',
            'free_support_months' => 'integer',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function location(): HasOne
    {
        return $this->hasOne(UserLocation::class);
    }

    public function skills(): HasMany
    {
        return $this->hasMany(UserSkill::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(UserEquipment::class);
    }

    /**
     * What to eager load when listing survivors by name, so their premium flair and crew tag show without a query per name.
     *
     * @var list<string>
     */
    public const NAMEPLATE_RELATIONS = ['role:id,key', 'cosmeticLoadout.profileFlair', 'crewMembership.crew:id,name,tag'];

    /**
     * The survivor's place in a crew, if they have joined one.
     */
    public function crewMembership(): HasOne
    {
        return $this->hasOne(CrewMember::class);
    }

    /**
     * Crews that have invited the survivor and are waiting for an answer.
     */
    public function crewInvites(): HasMany
    {
        return $this->hasMany(CrewInvite::class);
    }

    /**
     * The crew the survivor belongs to, or null.
     */
    public function crew(): ?Crew
    {
        return $this->crewMembership?->crew;
    }

    public function cosmeticLoadout(): HasOne
    {
        return $this->hasOne(UserCosmeticLoadout::class);
    }

    /**
     * Cosmetics the survivor has received. They stay theirs after a membership ends.
     */
    public function cosmetics(): BelongsToMany
    {
        return $this->belongsToMany(PremiumCosmetic::class, 'user_cosmetics')->withPivot('received_at');
    }

    public function cosmeticPresets(): HasMany
    {
        return $this->hasMany(CosmeticPreset::class);
    }

    public function supporterPayments(): HasMany
    {
        return $this->hasMany(SupporterPayment::class);
    }

    public function activeWork(): HasOne
    {
        return $this->hasOne(UserWork::class);
    }

    public function troubleEncounter(): HasOne
    {
        return $this->hasOne(TroubleEncounter::class);
    }

    public function cityVisits(): HasMany
    {
        return $this->hasMany(CityVisit::class);
    }

    public function userQuests(): HasMany
    {
        return $this->hasMany(UserQuest::class);
    }

    /**
     * Achievements the survivor has unlocked, with when.
     */
    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class)->withPivot('unlocked_at', 'notified_at');
    }

    public function radioMessages(): HasMany
    {
        return $this->hasMany(RadioMessage::class);
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(Idea::class);
    }

    public function feedbackReports(): HasMany
    {
        return $this->hasMany(FeedbackReport::class);
    }

    public function activeMutes(): HasMany
    {
        return $this->hasMany(UserMute::class, 'target_user_id')
            ->where('ends_at', '>', now());
    }

    /**
     * Uses the role relation when it's already loaded (lists of survivors eager load it), otherwise asks the database.
     */
    protected function roleKey(): Attribute
    {
        return Attribute::get(fn (): string => ($this->relationLoaded('role') && $this->role?->id === $this->role_id
            ? $this->role->key
            : $this->role()->value('key')) ?? 'user');
    }

    public function isAdmin(): bool
    {
        return $this->role_key === 'admin';
    }

    public function isModerator(): bool
    {
        return $this->isAdmin() || $this->role_key === 'moderator';
    }

    /**
     * Titles earned from skill tier milestones, such as "Veteran Fishing", highest tier first.
     *
     * @return list<string>
     */
    public function earnedTitles(): array
    {
        $tiers = config('progression.tiers');

        $achievementTitles = $this->achievements()->whereNotNull('title')->orderBy('sort_order')->pluck('title')->all();

        return collect($achievementTitles)->concat($this->skills()
            ->with('skill:id,display_name')
            ->where('level', '>=', min(array_keys($tiers)))
            ->orderByDesc('level')
            ->get()
            ->flatMap(fn (UserSkill $userSkill): array => collect($tiers)
                ->filter(fn (string $tierName, int $tierLevel): bool => $userSkill->level >= $tierLevel)
                ->reverse()
                ->map(fn (string $tierName): string => "{$tierName} {$userSkill->skill?->display_name}")
                ->values()
                ->all())
            ->all())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Whether the survivor is an active supporter, whatever their role: for life, for as long as they have paid,
     * or with a complimentary membership (premium_active) from an admin.
     */
    public function hasPremiumEntitlement(): bool
    {
        return $this->premium_active
            || $this->lifetime_supporter_at !== null
            || ($this->premium_until?->isFuture() ?? false);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveSupporters(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('premium_active', true)
            ->orWhereNotNull('lifetime_supporter_at')
            ->orWhere('premium_until', '>', now()));
    }

    /**
     * How many months of support the survivor's payments add up to, which decides the rewards they have earned.
     * A complimentary membership counts as a year, and free months earned by recruiting count too.
     */
    public function monthsOfSupport(): int
    {
        $paidMonths = $this->supporterPayments()->kept()->get()
            ->sum(fn (SupporterPayment $payment): int => $payment->plan->months());

        return max($paidMonths + $this->free_support_months, $this->premium_active ? SupporterPlan::Yearly->months() : 0);
    }

    public function ownsCosmetic(PremiumCosmetic $cosmetic): bool
    {
        return $this->cosmetics()->whereKey($cosmetic->id)->exists();
    }

    /**
     * The cosmetic the survivor wears in a loadout slot. Only cosmetics they own can get into a loadout.
     *
     * @param  'outfitSkin'|'uiTheme'|'profileFlair'|'pdaSkin'  $slot
     */
    public function equippedCosmetic(string $slot): ?PremiumCosmetic
    {
        return $this->cosmeticLoadout?->{$slot};
    }

    public function canPerformTask(string $taskKey): bool
    {
        if ($taskKey === 'equip_cosmetic') {
            return $this->hasPremiumEntitlement() || $this->cosmetics()->exists();
        }

        // The city menu eager loads role.tasks, so it can answer many of these without asking again.
        if ($this->relationLoaded('role') && $this->role?->id === $this->role_id && $this->role->relationLoaded('tasks')) {
            return $this->role->tasks->contains('key', $taskKey);
        }

        return $this->role()
            ->with('tasks:id,key')
            ->first()
            ?->tasks
            ->contains('key', $taskKey) ?? false;
    }

    /**
     * Why the player cannot start a city action or route right now, or null when they can.
     */
    public function cityActionRestriction(): ?string
    {
        return match (true) {
            $this->hasActiveWork() => 'Finish or cancel your current work before starting another action or route.',
            $this->recoveryRestriction() !== null => $this->recoveryRestriction(),
            $this->isHeldByTrouble() => 'Trouble is blocking your way. Deal with it before doing anything else here.',
            default => $this->denialReasonForTask('city_action_perform'),
        };
    }

    /**
     * Why the survivor cannot work or travel while recovering from their last death, or null once they can.
     */
    public function recoveryRestriction(): ?string
    {
        if ($this->recovering_until === null || ! $this->recovering_until->isFuture()) {
            return null;
        }

        return "You are still recovering from your collapse. You can work or travel again {$this->recovering_until->diffForHumans()}.";
    }

    /**
     * Whether trouble met on arrival still has to be dealt with before the survivor can act in this city.
     */
    public function isHeldByTrouble(): bool
    {
        return $this->relationLoaded('troubleEncounter')
            ? $this->troubleEncounter !== null
            : $this->troubleEncounter()->exists();
    }

    public function denialReasonForTask(string $taskKey): ?string
    {
        if ($this->canPerformTask($taskKey)) {
            return null;
        }

        return match ($taskKey) {
            'city_action_perform' => 'Your current role cannot travel or perform city actions.',
            'chat_send' => 'Your current role cannot access radio chat.',
            'trade_create' => 'Your current role cannot access the trade board.',
            'combat_initiate' => 'Your current role cannot start fights.',
            'equip_cosmetic' => 'Cosmetics are a thank-you for supporters.',
            default => 'You cannot perform that action right now.',
        };
    }

    /**
     * The total of one bonus across everything the survivor wears, up to its cap in config/equipment.php.
     * Work speed only counts items that speed up the given skill.
     *
     * @param  'work_speed'|'hunger_reduction'|'fatigue_reduction'|'healing_bonus'|'radiation_protection'  $bonus
     */
    public function equipmentBonusPercent(string $bonus, ?string $skillKey = null): int
    {
        $column = $bonus === 'work_speed' ? 'work_speed_bonus_percent' : "{$bonus}_percent";

        $total = $this->wornItems()
            ->filter(fn (Item $item): bool => $bonus !== 'work_speed' || ($skillKey !== null && $item->bonus_skill_key === $skillKey))
            ->sum(fn (Item $item): int => (int) $item->{$column});

        return min((int) config("equipment.caps.{$bonus}", 0), $total);
    }

    /**
     * The stronger of the weapons held in the survivor's arms, if any.
     */
    public function heldWeapon(): ?Item
    {
        return $this->wornItems()
            ->filter(fn (Item $item): bool => $item->equip_slot === 'arm' && $item->isWeapon())
            ->sortByDesc('attack_bonus')
            ->first();
    }

    /**
     * The worn item with the highest defence bonus, if any.
     */
    public function wornArmour(): ?Item
    {
        return $this->wornItems()
            ->filter(fn (Item $item): bool => $item->isArmour())
            ->sortByDesc('defence_bonus')
            ->first();
    }

    /**
     * Everything the survivor is wearing or holding that still works. Broken gear (worn down to 0
     * durability) does nothing until it is repaired.
     *
     * @return Collection<int, Item>
     */
    public function wornItems(): Collection
    {
        $this->loadMissing('equipment.item', 'gearConditions');
        $brokenItemIds = $this->gearConditions->where('durability', '<=', 0)->pluck('item_id')->all();

        return $this->equipment->pluck('item')->filter()->reject(fn (Item $item): bool => in_array($item->id, $brokenItemIds, true))->values();
    }

    /**
     * How worn the survivor's gear is; gear without a row is as new.
     */
    public function gearConditions(): HasMany
    {
        return $this->hasMany(GearCondition::class);
    }

    /**
     * The durability of one piece of the survivor's gear, out of 100.
     */
    public function durabilityOf(Item $item): int
    {
        $this->loadMissing('gearConditions');

        return (int) ($this->gearConditions->firstWhere('item_id', $item->id)?->durability ?? 100);
    }

    public function skillFor(string $skillKey): ?UserSkill
    {
        return $this->skills
            ->first(fn (UserSkill $skill) => $skill->skill?->key === $skillKey);
    }

    /**
     * The higher of the survivor's melee and ranged levels, which is what they duel with.
     */
    public function bestCombatLevel(): int
    {
        $this->loadMissing('skills.skill');

        return (int) collect(Enemy::COMBAT_SKILLS)->max(fn (string $skillKey): int => $this->skillFor($skillKey)?->level ?? 1);
    }

    /**
     * Whether the survivor has fought a duel that counts for the ladder.
     */
    public function isOnDuelLadder(): bool
    {
        return $this->duels_won + $this->duels_lost + $this->duels_drawn > 0;
    }

    public function hasActiveWork(): bool
    {
        return $this->relationLoaded('activeWork')
            ? $this->activeWork !== null
            : $this->activeWork()->exists();
    }

    public function isMuted(): bool
    {
        return $this->activeMutes()->exists();
    }

    /**
     * Survivors start with a little scrip in their pocket; the ledger records it so it always adds up.
     */
    protected function recordStartingScrip(): void
    {
        $startingScrip = (int) self::query()->whereKey($this->id)->value('scrip');

        if ($startingScrip > 0) {
            ScripTransaction::query()->create(['user_id' => $this->id, 'amount' => $startingScrip, 'source' => ScripSource::StartingScrip]);
        }
    }

    protected function initializeGameProfile(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        if ($this->role_id === null) {
            $this->forceFill([
                'role_id' => Role::query()->where('key', 'user')->value('id'),
            ])->saveQuietly();
        }

        if (Schema::hasTable('cities') && Schema::hasTable('user_locations') && ! $this->location()->exists()) {
            $defaultCity = City::query()
                ->with('country:id')
                ->where('city', 'Kyiv')
                ->first() ?? City::query()->with('country:id')->first();

            if ($defaultCity !== null) {
                $this->location()->create([
                    'country_id' => $defaultCity->country_id,
                    'city_id' => $defaultCity->id,
                ]);

                if (Schema::hasTable('city_visits')) {
                    $this->cityVisits()->firstOrCreate(['city_id' => $defaultCity->id]);
                }
            }
        }

        if (Schema::hasTable('skills') && Schema::hasTable('user_skills')) {
            Skill::query()
                ->select(['id'])
                ->get()
                ->each(fn (Skill $skill) => $this->skills()->firstOrCreate(
                    ['skill_id' => $skill->id],
                    ['level' => 1, 'xp' => 0],
                ));
        }

        if (Schema::hasTable('user_cosmetic_loadouts')) {
            $this->cosmeticLoadout()->firstOrCreate();
        }
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }
}
