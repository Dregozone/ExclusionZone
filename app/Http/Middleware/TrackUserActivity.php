<?php

namespace App\Http\Middleware;

use App\Http\Controllers\DailyStatsController;
use App\Models\User;
use App\Models\UserActiveDay;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * How stale last_active_at may get before it is written again. It's kept short so the city menu's
     * "who's here" list (survivors active in the last few minutes) stays accurate.
     */
    public const UPDATE_EVERY_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $this->isDueAnUpdate($user)) {
            $user->forceFill(['last_active_at' => now()])->saveQuietly();

            UserActiveDay::query()->insertOrIgnore([
                'user_id' => $user->id,
                'active_on' => now(DailyStatsController::TIMEZONE)->toDateString(),
            ]);
        }

        return $next($request);
    }

    /**
     * Activity is written at most every few minutes, and again as soon as a new day starts so each active day is recorded.
     */
    private function isDueAnUpdate(User $user): bool
    {
        if ($user->last_active_at === null || $user->last_active_at->lte(now()->subMinutes(self::UPDATE_EVERY_MINUTES))) {
            return true;
        }

        return $user->last_active_at->copy()->setTimezone(DailyStatsController::TIMEZONE)->toDateString()
            !== now(DailyStatsController::TIMEZONE)->toDateString();
    }
}
