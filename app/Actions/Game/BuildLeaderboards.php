<?php

namespace App\Actions\Game;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Leaderboard queries for the high scores and profiles. Each board is a query of rows with
 * user_id, name, score and tiebreak, ranked by score, then tiebreak, then the older account.
 */
class BuildLeaderboards
{
    public const TIMEZONE = 'Europe/London';

    /**
     * Every survivor by total level across all skills, with total XP within levels breaking ties.
     */
    public function totalLevel(): Builder
    {
        return DB::table('users')
            ->join('user_skills', 'user_skills.user_id', '=', 'users.id')
            ->groupBy('users.id', 'users.name', 'users.display_title')
            ->select([
                'users.id as user_id',
                'users.name',
                'users.display_title',
                DB::raw('sum(user_skills.level) as score'),
                DB::raw('sum(user_skills.xp) as tiebreak'),
            ]);
    }

    /**
     * XP gained this week (since Monday, UK time), in one skill or all of them.
     */
    public function weeklyXp(?int $skillId = null): Builder
    {
        return DB::table('skill_xp_gains')
            ->join('users', 'users.id', '=', 'skill_xp_gains.user_id')
            ->where('skill_xp_gains.created_at', '>=', $this->weekStart()->utc())
            ->when($skillId !== null, fn (Builder $query) => $query->where('skill_xp_gains.skill_id', $skillId))
            ->groupBy('users.id', 'users.name', 'users.display_title')
            ->select([
                'users.id as user_id',
                'users.name',
                'users.display_title',
                DB::raw('sum(skill_xp_gains.xp) as score'),
                DB::raw('count(*) as tiebreak'),
            ]);
    }

    /**
     * Survivors standing in a city right now, by total level.
     */
    public function city(int $cityId): Builder
    {
        return $this->totalLevel()
            ->join('user_locations', 'user_locations.user_id', '=', 'users.id')
            ->where('user_locations.city_id', $cityId);
    }

    /**
     * The duel ladder: survivors who have fought a rated duel, by rating, with wins breaking ties.
     */
    public function duels(): Builder
    {
        return DB::table('users')
            ->whereRaw('duels_won + duels_lost + duels_drawn > 0')
            ->select([
                'users.id as user_id',
                'users.name',
                'users.display_title',
                'users.duel_rating as score',
                'users.duels_won as tiebreak',
            ]);
    }

    /**
     * A board ready to show or paginate, best first.
     */
    public function ranked(Builder $board): Builder
    {
        return DB::query()
            ->fromSub($board, 'board')
            ->orderByDesc('score')
            ->orderByDesc('tiebreak')
            ->orderBy('user_id');
    }

    /**
     * Where a survivor stands on a board, from 1; null when they aren't on it.
     */
    public function rankOf(Builder $board, int $userId): ?int
    {
        $mine = DB::query()->fromSub($board, 'board')->where('user_id', $userId)->first();

        if ($mine === null) {
            return null;
        }

        return DB::query()
            ->fromSub($board, 'board')
            ->where(fn (Builder $query) => $query
                ->where('score', '>', $mine->score)
                ->orWhere(fn (Builder $query) => $query->where('score', $mine->score)->where('tiebreak', '>', $mine->tiebreak))
                ->orWhere(fn (Builder $query) => $query->where('score', $mine->score)->where('tiebreak', $mine->tiebreak)->where('user_id', '<', $userId)))
            ->count() + 1;
    }

    public function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfWeek();
    }
}
