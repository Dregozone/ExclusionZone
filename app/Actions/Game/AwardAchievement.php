<?php

namespace App\Actions\Game;

use App\Models\Achievement;
use App\Models\City;
use App\Models\CityVisit;
use App\Models\Trade;
use App\Models\User;
use App\TradeStatus;
use Illuminate\Support\Facades\DB;

/**
 * Unlocks achievements as survivors play. Game actions call check() with the trigger that just
 * happened (a level gained, a city visited, an enemy killed and so on); every achievement for that
 * trigger the survivor meets and doesn't hold yet is awarded once. The city menu shows a toast for
 * each new one, and the PDA raises an alert on its Achievements tab.
 */
class AwardAchievement
{
    /**
     * @param  array{enemy_key?: string, quest_name?: string}  $context
     * @return list<Achievement> the achievements newly unlocked
     */
    public function check(User $user, string $trigger, array $context = []): array
    {
        $alreadyUnlocked = DB::table('achievement_user')->where('user_id', $user->id)->pluck('achievement_id');

        return Achievement::query()
            ->where('trigger', $trigger)
            ->whereNotIn('id', $alreadyUnlocked)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (Achievement $achievement): bool => $this->isMet($user, $achievement, $context))
            ->filter(fn (Achievement $achievement): bool => $this->award($user, $achievement))
            ->values()
            ->all();
    }

    /**
     * Give the survivor an achievement. Returns false if they already had it.
     */
    public function award(User $user, Achievement $achievement): bool
    {
        return DB::table('achievement_user')->insertOrIgnore([
            'achievement_id' => $achievement->id,
            'user_id' => $user->id,
            'unlocked_at' => now(),
        ]) > 0;
    }

    /**
     * @param  array{enemy_key?: string, quest_name?: string}  $context
     */
    private function isMet(User $user, Achievement $achievement, array $context): bool
    {
        return match ($achievement->trigger) {
            'skill_level' => (int) $user->skills()->max('level') >= $achievement->threshold,
            'total_level' => (int) $user->skills()->sum('level') >= $achievement->threshold,
            'continent_visited' => $this->hasVisitedEveryCity($user, $achievement->target),
            'all_cities_visited' => $this->hasVisitedEveryCity($user),
            'storm_survived', 'revived' => true,
            'enemy_killed' => ($context['enemy_key'] ?? null) === $achievement->target,
            'bazaar_scrip' => (int) $user->fresh()->bazaar_scrip_earned >= $achievement->threshold,
            'trades_completed' => Trade::query()->involving($user)->where('status', TradeStatus::Completed)->count() >= $achievement->threshold,
            'quest_completed' => ($context['quest_name'] ?? null) === $achievement->target,
            default => false,
        };
    }

    private function hasVisitedEveryCity(User $user, ?string $continent = null): bool
    {
        $cityIds = City::query()
            ->when($continent !== null, fn ($query) => $query->whereRelation('country', 'continent', $continent))
            ->pluck('id');

        return $cityIds->isNotEmpty()
            && CityVisit::query()->where('user_id', $user->id)->whereIn('city_id', $cityIds)->distinct()->count('city_id') === $cityIds->count();
    }
}
