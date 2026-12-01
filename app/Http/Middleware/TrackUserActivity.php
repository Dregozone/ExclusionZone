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
     * Activity is written at most hourly, and again as soon as a new day starts so each active day is recorded.
     */
    private function isDueAnUpdate(User $user): bool
    {
        if ($user->last_active_at === null || $user->last_active_at->lt(now()->subHour())) {
            return true;
        }

        return $user->last_active_at->copy()->setTimezone(DailyStatsController::TIMEZONE)->toDateString()
            !== now(DailyStatsController::TIMEZONE)->toDateString();
    }
}
