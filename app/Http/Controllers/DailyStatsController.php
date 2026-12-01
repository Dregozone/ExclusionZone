<?php

namespace App\Http\Controllers;

use App\ActivityType;
use App\Console\Commands\AdvanceWorkLoops;
use App\Console\Commands\RollWeather;
use App\Models\ActivityEvent;
use App\Models\CityAction;
use App\Models\Login;
use App\Models\RadioMessage;
use App\Models\Trade;
use App\Models\User;
use App\Models\UserActiveDay;
use App\TradeStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DailyStatsController extends Controller
{
    public const TIMEZONE = 'Europe/London';

    /**
     * The days after sign-up that retention is reported for.
     */
    private const RETENTION_DAYS = [1, 7, 30];

    /**
     * How stale each scheduled command's last run may be, in minutes, before it counts as stopped.
     */
    private const WORK_LOOPS_STALE_AFTER_MINUTES = 5;

    private const WEATHER_STALE_AFTER_MINUTES = 70;

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $day = isset($validated['date'])
            ? now(self::TIMEZONE)->setTimezone(self::TIMEZONE)->modify($validated['date'])->startOfDay()
            : now(self::TIMEZONE)->subDay()->startOfDay();

        $start = $day->copy()->utc();
        $end = $day->copy()->endOfDay()->utc();

        $logins = Login::query()->whereBetween('created_at', [$start, $end]);

        return response()->json([
            'app' => 'Exclusion Zone',
            'date' => $day->toDateString(),
            'signups' => User::query()->whereBetween('created_at', [$start, $end])->count(),
            'logins' => [
                'total' => (clone $logins)->count(),
                'unique' => (clone $logins)->distinct()->count('user_id'),
            ],
            'users' => [
                'total' => User::query()->where('created_at', '<=', $end)->count(),
                'active_7d' => $this->activeSince($end->copy()->subDays(7), $end),
                'active_30d' => $this->activeSince($end->copy()->subDays(30), $end),
            ],
            'retention' => $this->retention($day),
            'activity' => $this->activity($start, $end),
            'funnel' => $this->funnel($start, $end),
            'health' => $this->health(),
        ]);
    }

    private function activeSince(CarbonInterface $since, CarbonInterface $until): int
    {
        return User::query()->whereBetween('last_active_at', [$since, $until])->count();
    }

    /**
     * Of the survivors who signed up 1, 7 and 30 days before the reported day, how many were active on it:
     * they used the game that day (recorded since this was added) or logged in that day.
     *
     * @return array<string, array{signups: int, active: int, percent: float|null}>
     */
    private function retention(CarbonInterface $day): array
    {
        $dayStart = $day->copy()->utc();
        $dayEnd = $day->copy()->endOfDay()->utc();

        return collect(self::RETENTION_DAYS)->mapWithKeys(function (int $daysAgo) use ($day, $dayStart, $dayEnd): array {
            $cohortDay = $day->copy()->subDays($daysAgo);
            $cohort = User::query()->whereBetween('created_at', [$cohortDay->copy()->utc(), $cohortDay->copy()->endOfDay()->utc()]);

            $signups = (clone $cohort)->count();

            $active = (clone $cohort)
                ->where(fn (Builder $query) => $query
                    ->whereIn('id', UserActiveDay::query()->select('user_id')->whereDate('active_on', $day->toDateString()))
                    ->orWhereIn('id', Login::query()->select('user_id')->whereBetween('created_at', [$dayStart, $dayEnd])))
                ->count();

            return ["d{$daysAgo}" => [
                'signups' => $signups,
                'active' => $active,
                'percent' => $signups === 0 ? null : round($active / $signups * 100, 1),
            ]];
        })->all();
    }

    /**
     * What survivors did on the reported day.
     *
     * @return array{loops_started: int, cycles_paid: int, travel_legs: int, deaths: int, radio_messages: int, trades_completed: int, bazaar_sales: int, top_actions: list<array{action: string, city: string|null, cycles: int}>}
     */
    private function activity(CarbonInterface $start, CarbonInterface $end): array
    {
        $events = fn (ActivityType $type): Builder => ActivityEvent::query()
            ->where('type', $type)
            ->whereBetween('created_at', [$start, $end]);

        $cyclesByAction = $events(ActivityType::CyclePaid)
            ->whereNotNull('city_action_id')
            ->selectRaw('city_action_id, sum(quantity) as cycles')
            ->groupBy('city_action_id')
            ->orderByDesc('cycles')
            ->orderBy('city_action_id')
            ->limit(5)
            ->get();

        $actions = CityAction::withTrashed()->with('city')->whereIn('id', $cyclesByAction->pluck('city_action_id'))->get()->keyBy('id');

        return [
            'loops_started' => $events(ActivityType::LoopStarted)->count(),
            'cycles_paid' => (int) $events(ActivityType::CyclePaid)->sum('quantity'),
            'travel_legs' => $events(ActivityType::TravelLeg)->count(),
            'deaths' => $events(ActivityType::Death)->count(),
            'radio_messages' => RadioMessage::query()->whereBetween('created_at', [$start, $end])->count(),
            'trades_completed' => Trade::query()->where('status', TradeStatus::Completed)->whereBetween('completed_at', [$start, $end])->count(),
            'bazaar_sales' => $events(ActivityType::BazaarSale)->count(),
            'top_actions' => $cyclesByAction->map(fn (ActivityEvent $row): array => [
                'action' => $actions->get($row->city_action_id)?->label ?? 'Removed action',
                'city' => $actions->get($row->city_action_id)?->city?->city,
                'cycles' => (int) $row->getAttribute('cycles'),
            ])->values()->all(),
        ];
    }

    /**
     * How far the reported day's sign-ups have got through their first steps, as of now.
     *
     * @return array{signups: int, started_first_loop: int, finished_first_cycle: int, travelled: int, sold_at_bazaar: int}
     */
    private function funnel(CarbonInterface $start, CarbonInterface $end): array
    {
        $signupIds = User::query()->whereBetween('created_at', [$start, $end])->pluck('id');

        $reached = fn (ActivityType $type): int => ActivityEvent::query()
            ->where('type', $type)
            ->whereIn('user_id', $signupIds)
            ->distinct()
            ->count('user_id');

        return [
            'signups' => $signupIds->count(),
            'started_first_loop' => $reached(ActivityType::LoopStarted),
            'finished_first_cycle' => $reached(ActivityType::CyclePaid),
            'travelled' => $reached(ActivityType::TravelLeg),
            'sold_at_bazaar' => $reached(ActivityType::BazaarSale),
        ];
    }

    /**
     * Whether the scheduled commands the game depends on are still running.
     *
     * @return array{scheduler_ok: bool, work_loops_last_finished_at: string|null, work_loops_ok: bool, weather_last_finished_at: string|null, weather_ok: bool}
     */
    private function health(): array
    {
        $workLoopsLastFinishedAt = $this->lastFinishedAt(AdvanceWorkLoops::LAST_FINISHED_CACHE_KEY);
        $weatherLastFinishedAt = $this->lastFinishedAt(RollWeather::LAST_FINISHED_CACHE_KEY);

        $workLoopsOk = $workLoopsLastFinishedAt?->gte(now()->subMinutes(self::WORK_LOOPS_STALE_AFTER_MINUTES)) ?? false;
        $weatherOk = $weatherLastFinishedAt?->gte(now()->subMinutes(self::WEATHER_STALE_AFTER_MINUTES)) ?? false;

        return [
            'scheduler_ok' => $workLoopsOk && $weatherOk,
            'work_loops_last_finished_at' => $workLoopsLastFinishedAt?->toIso8601String(),
            'work_loops_ok' => $workLoopsOk,
            'weather_last_finished_at' => $weatherLastFinishedAt?->toIso8601String(),
            'weather_ok' => $weatherOk,
        ];
    }

    private function lastFinishedAt(string $cacheKey): ?Carbon
    {
        $value = Cache::get($cacheKey);

        return is_string($value) ? Carbon::parse($value) : null;
    }
}
