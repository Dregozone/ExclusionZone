<?php

namespace App\Actions\Game;

use App\Models\City;
use App\Models\CityVisit;
use App\Models\TroubleEncounter;
use App\Models\TroubleType;
use App\Models\User;
use App\Models\UserWork;
use App\Models\WorldEvent;
use App\WorldEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Lottery;

class MeetTroubleOnArrival
{
    /**
     * Record the survivor's arrival and roll the city's trouble chance: the full chance on a first
     * visit, a fraction of it on a return. Running back from trouble never meets more of it.
     */
    public function __invoke(User $user, City $city, UserWork $leg): ?TroubleEncounter
    {
        $isFirstVisit = CityVisit::query()->firstOrCreate(['user_id' => $user->id, 'city_id' => $city->id])->wasRecentlyCreated;

        if ($isFirstVisit) {
            $awardAchievement = app(AwardAchievement::class);
            $awardAchievement->check($user, 'continent_visited');
            $awardAchievement->check($user, 'all_cities_visited');
        }

        if (! config('trouble.enabled') || $leg->is_retreat || $user->isHeldByTrouble()) {
            return null;
        }

        $chancePercent = $this->chancePercent($city, $isFirstVisit);

        if ($chancePercent <= 0 || ! Lottery::odds($chancePercent, 100)->choose()) {
            return null;
        }

        $troubleType = $this->troubleTypesFor($city)->inRandomOrder()->first();

        if ($troubleType === null) {
            return null;
        }

        return TroubleEncounter::query()->create([
            'user_id' => $user->id,
            'city_id' => $city->id,
            'trouble_type_id' => $troubleType->id,
            'origin_city_id' => $leg->origin_city_id,
            'queued_city_ids' => $leg->queuedCityIds(),
        ]);
    }

    /**
     * Trouble that can wait at this city: everywhere-trouble, plus regional trouble for its continent
     * when the city is dangerous enough for it.
     *
     * @return Builder<TroubleType>
     */
    public function troubleTypesFor(City $city): Builder
    {
        $continent = $city->loadMissing('country:id,continent')->country?->continent;

        return TroubleType::query()
            ->where(fn (Builder $query) => $query->whereNull('continent')->orWhere('continent', $continent))
            ->where('min_trouble_chance_pct', '<=', (int) $city->trouble_chance_pct);
    }

    /**
     * The city's trouble chance, raised by any raider surge over it, then cut down on a return visit.
     */
    public function chancePercent(City $city, bool $isFirstVisit): int
    {
        $chancePercent = min(100, (int) $city->trouble_chance_pct
            + WorldEvent::modifierTotal($city->id, WorldEventType::RaiderSurge, 'trouble_chance_bonus_percent'));

        return $isFirstVisit
            ? $chancePercent
            : (int) round($chancePercent * (int) config('trouble.return_visit_chance_percent') / 100);
    }
}
