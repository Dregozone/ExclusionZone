<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PremiumCosmetic extends Model
{
    /**
     * Where each wearable type sits in a loadout. Radio emotes aren't worn; they are sent.
     */
    public const LOADOUT_COLUMNS = [
        'outfit_skin' => 'outfit_skin_id',
        'ui_theme' => 'ui_theme_id',
        'profile_flair' => 'profile_flair_id',
        'pda_skin' => 'pda_skin_id',
    ];

    protected $fillable = [
        'cosmetic_type',
        'name',
        'description',
        'gameplay_bonus',
        'months_required',
        'lifetime_only',
        'available_from',
        'available_until',
        'recruiting_reward',
    ];

    protected function casts(): array
    {
        return [
            'months_required' => 'integer',
            'lifetime_only' => 'boolean',
            'available_from' => 'immutable_date',
            'available_until' => 'immutable_date',
        ];
    }

    /**
     * Cosmetics being handed out today: everything without a season, and what is in season.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInSeason(Builder $query): void
    {
        $query
            ->where(fn (Builder $query) => $query->whereNull('available_from')->orWhereDate('available_from', '<=', today()))
            ->where(fn (Builder $query) => $query->whereNull('available_until')->orWhereDate('available_until', '>=', today()));
    }

    /**
     * What supporting the Zone earns, which leaves out looks only recruiting survivors does.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForSupporters(Builder $query): void
    {
        $query->whereNull('recruiting_reward');
    }

    /**
     * The key the look is styled by: `ez-theme-{key}` for UI themes, `ez-flair-{key}` for flair, `ez-outfit-{key}`
     * for outfits and `ez-pda-{key}` for PDA skins.
     */
    public function styleKey(): string
    {
        return Str::slug($this->name);
    }

    public function isEmote(): bool
    {
        return $this->cosmetic_type === 'radio_emote';
    }

    /**
     * How a survivor comes by it.
     */
    public function unlockLabel(): string
    {
        return match (true) {
            $this->recruiting_reward !== null => $this->recruitingLabel(),
            $this->lifetime_only => 'Lifetime supporters',
            $this->available_until !== null => 'Seasonal, until '.$this->available_until->format('j M Y'),
            $this->months_required > 1 => "{$this->months_required} months of support",
            default => 'Starter kit',
        };
    }

    /**
     * What earns a recruiting look: "recruits_3" is 3 recruits who finished their first day.
     */
    private function recruitingLabel(): string
    {
        $recruits = (int) Str::after($this->recruiting_reward, 'recruits_');

        return match ($this->recruiting_reward) {
            'joined' => 'Join through a friend',
            'finished' => 'Join through a friend and finish your first day',
            'paid' => 'Recruit a supporter',
            'retained' => 'Recruit a supporter who stays '.config('recruiting.retained_after_days').' days',
            default => 'Recruit '.$recruits.' '.Str::plural('survivor', $recruits),
        };
    }
}
