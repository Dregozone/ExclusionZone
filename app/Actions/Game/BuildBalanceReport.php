<?php

namespace App\Actions\Game;

use App\ActivityType;
use App\Models\ActivityEvent;
use App\Models\City;
use App\Models\CityAction;
use App\Models\ScripTransaction;
use App\Models\User;
use App\ScripSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the admin balance dashboard: scrip created and destroyed, scrip in circulation,
 * what each city action really pays per hour, how survivors die, where they travel and who earns most.
 */
class BuildBalanceReport
{
    /**
     * @return array{
     *     days: int,
     *     circulation: int,
     *     daily_flow: list<array{day: string, created: int, destroyed: int}>,
     *     by_source: list<array{label: string, amount: int}>,
     *     actions: list<array{label: string, city: string, cycles: int, xp_per_hour: int, scrip_per_hour: int}>,
     *     deaths: list<array{cause: string, count: int}>,
     *     routes: list<array{from: string, to: string, count: int}>,
     *     top_earners: list<array{name: string, earned: int}>
     * }
     */
    public function __invoke(int $days = 14): array
    {
        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();

        return [
            'days' => $days,
            'circulation' => (int) User::query()->sum('scrip'),
            'daily_flow' => $this->dailyFlow($since, $days),
            'by_source' => ScripTransaction::query()
                ->where('created_at', '>=', $since)
                ->selectRaw('source, sum(amount) as amount')
                ->groupBy('source')
                ->orderByRaw('sum(amount) desc')
                ->get()
                ->map(fn (ScripTransaction $row): array => ['label' => $row->source->label(), 'amount' => (int) $row->amount])
                ->all(),
            'actions' => $this->actionRates($since),
            'deaths' => ActivityEvent::query()
                ->where('type', ActivityType::Death)
                ->where('created_at', '>=', $since)
                ->selectRaw('detail, count(*) as aggregate')
                ->groupBy('detail')
                ->orderByDesc('aggregate')
                ->get()
                ->map(fn (ActivityEvent $row): array => ['cause' => $row->detail === null ? 'Unknown' : str($row->detail)->headline()->toString(), 'count' => (int) $row->aggregate])
                ->all(),
            'routes' => $this->topRoutes($since),
            'top_earners' => $this->topEarners($since),
        ];
    }

    /**
     * @return list<array{day: string, created: int, destroyed: int}>
     */
    private function dailyFlow(CarbonImmutable $since, int $days): array
    {
        $rows = ScripTransaction::query()
            ->where('created_at', '>=', $since)
            ->whereIn('source', ScripSource::flowValues())
            ->selectRaw('date(created_at) as day, sum(case when amount > 0 then amount else 0 end) as created, sum(case when amount < 0 then -amount else 0 end) as destroyed')
            ->groupByRaw('date(created_at)')
            ->get()
            ->keyBy(fn (ScripTransaction $row): string => (string) $row->getAttribute('day'));

        return collect(range(0, $days - 1))
            ->map(fn (int $offset): string => $since->addDays($offset)->toDateString())
            ->map(fn (string $day): array => [
                'day' => $day,
                'created' => (int) ($rows->get($day)?->getAttribute('created') ?? 0),
                'destroyed' => (int) ($rows->get($day)?->getAttribute('destroyed') ?? 0),
            ])
            ->all();
    }

    /**
     * XP and bazaar value per hour of work for each city action, from the cycles survivors really finished.
     *
     * @return list<array{label: string, city: string, cycles: int, xp_per_hour: int, scrip_per_hour: int}>
     */
    private function actionRates(CarbonImmutable $since): array
    {
        $rows = ActivityEvent::query()
            ->where('type', ActivityType::CyclePaid)
            ->where('created_at', '>=', $since)
            ->whereNotNull('city_action_id')
            ->whereNotNull('duration_seconds')
            ->selectRaw('city_action_id, count(*) as cycles, sum(xp) as xp, sum(scrip_value) as scrip, sum(duration_seconds) as seconds')
            ->groupBy('city_action_id')
            ->get();

        $actions = CityAction::query()->withTrashed()->with('city:id,city')->whereKey($rows->pluck('city_action_id'))->get()->keyBy('id');

        return $rows
            ->map(function (ActivityEvent $row) use ($actions): array {
                $hours = max(1, (int) $row->getAttribute('seconds')) / 3600;

                return [
                    'label' => $actions->get($row->city_action_id)?->label ?? 'Removed action',
                    'city' => $actions->get($row->city_action_id)?->city?->city ?? '',
                    'cycles' => (int) $row->getAttribute('cycles'),
                    'xp_per_hour' => (int) round((int) $row->getAttribute('xp') / $hours),
                    'scrip_per_hour' => (int) round((int) $row->getAttribute('scrip') / $hours),
                ];
            })
            ->sortByDesc('scrip_per_hour')
            ->values()
            ->all();
    }

    /**
     * @return list<array{from: string, to: string, count: int}>
     */
    private function topRoutes(CarbonImmutable $since): array
    {
        $rows = ActivityEvent::query()
            ->where('type', ActivityType::TravelLeg)
            ->where('created_at', '>=', $since)
            ->whereNotNull('destination_city_id')
            ->selectRaw('origin_city_id, destination_city_id, count(*) as aggregate')
            ->groupBy('origin_city_id', 'destination_city_id')
            ->orderByDesc('aggregate')
            ->limit(10)
            ->get();

        $names = City::query()->withTrashed()->whereKey($rows->pluck('origin_city_id')->merge($rows->pluck('destination_city_id'))->filter()->unique())->pluck('city', 'id');

        return $rows->map(fn (ActivityEvent $row): array => [
            'from' => $names[$row->origin_city_id] ?? 'Unknown',
            'to' => $names[$row->destination_city_id] ?? 'Unknown',
            'count' => (int) $row->getAttribute('aggregate'),
        ])->all();
    }

    /**
     * @return list<array{name: string, earned: int}>
     */
    private function topEarners(CarbonImmutable $since): array
    {
        $earnings = ScripTransaction::query()
            ->where('created_at', '>=', $since)
            ->where('amount', '>', 0)
            ->whereNotIn('source', [ScripSource::OpeningBalance->value, ScripSource::StartingScrip->value])
            ->select('user_id', DB::raw('sum(amount) as earned'))
            ->groupBy('user_id')
            ->orderByDesc('earned')
            ->limit(10)
            ->get();

        /** @var Collection<int, string> $names */
        $names = User::query()->whereKey($earnings->pluck('user_id'))->pluck('name', 'id');

        return $earnings->map(fn (ScripTransaction $row): array => [
            'name' => $names[$row->user_id] ?? 'Unknown',
            'earned' => (int) $row->getAttribute('earned'),
        ])->all();
    }
}
