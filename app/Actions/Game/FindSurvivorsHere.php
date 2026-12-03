<?php

namespace App\Actions\Game;

use App\Models\City;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Other survivors standing in the same city who were active recently, for the city menu's
 * "who's here" list, so survivors notice each other and can meet to trade.
 */
class FindSurvivorsHere
{
    /**
     * @return Collection<int, User>
     */
    public function __invoke(User $user, ?City $city): Collection
    {
        if ($city === null) {
            return collect();
        }

        return User::query()
            ->whereKeyNot($user->id)
            ->whereHas('location', fn (Builder $query) => $query->where('city_id', $city->id))
            ->where('last_active_at', '>=', now()->subMinutes((int) config('radio.whos_here_minutes')))
            ->orderByDesc('last_active_at')
            ->orderBy('name')
            ->limit((int) config('radio.whos_here_limit'))
            ->with(User::NAMEPLATE_RELATIONS)
            ->get(['id', 'name', 'role_id', 'premium_active', 'display_title', 'last_active_at']);
    }
}
