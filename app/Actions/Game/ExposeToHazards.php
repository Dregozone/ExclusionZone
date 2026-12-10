<?php

namespace App\Actions\Game;

use App\HarmCause;
use App\Models\City;
use App\Models\User;
use App\Models\UserWork;
use App\Models\WorldEvent;
use App\Weather;
use App\WorldEventType;
use Carbon\CarbonInterface;
use Illuminate\Support\Lottery;

/**
 * The Zone hurts survivors who work and travel in it: storms, radiation and accidents on dangerous work.
 */
class ExposeToHazards
{
    public function __construct(public TrackSurvivalNeeds $trackSurvivalNeeds) {}

    /**
     * Harm from a finished cycle of a city action: its own accident chance, the storm it was
     * worked in, and the radiation of its city.
     *
     * @return array{died: bool, injuries: string}
     */
    public function afterWorkCycle(User $user, UserWork $work): array
    {
        $action = $work->cityAction;

        return $this->exposeInWeather($user, $work->weather, [
            [HarmCause::Accident, (int) $action?->hazard_chance_pct, (int) $action?->hazard_damage],
            ...$this->stormAndRadiation($user, $work->weather, $action?->city, $work->available_at),
        ]);
    }

    /**
     * Harm from a finished travel leg: the storm it was walked in and the radiation where it arrived.
     *
     * @return array{died: bool, injuries: string}
     */
    public function afterTravelLeg(User $user, City $arrival, Weather $weather): array
    {
        return $this->exposeInWeather($user, $weather, $this->stormAndRadiation($user, $weather, $arrival));
    }

    /**
     * @return list<array{0: HarmCause, 1: int, 2: int}>
     */
    private function stormAndRadiation(User $user, ?Weather $weather, ?City $city, ?CarbonInterface $at = null): array
    {
        return [
            [
                HarmCause::Storm,
                $weather === Weather::Storm ? (int) config('survival.environment.storm_harm_chance_pct') : 0,
                (int) config('survival.environment.storm_damage'),
            ],
            [HarmCause::Radiation, 100, $this->radiationDamageFor($user, $city, $at)],
        ];
    }

    /**
     * The city's radiation damage, plus any radiation storm over it, less what the survivor's gas mask,
     * suit or other worn gear turns aside.
     */
    private function radiationDamageFor(User $user, ?City $city, ?CarbonInterface $at = null): int
    {
        $damage = (int) $city?->radiation_damage
            + WorldEvent::modifierTotal($city?->id, WorldEventType::RadiationStorm, 'radiation_damage_bonus', $at);

        return (int) round($damage * (100 - $user->equipmentBonusPercent('radiation_protection')) / 100);
    }

    /**
     * Expose the survivor, and if they came through a storm with their health at a critical level, that's an achievement.
     *
     * @param  list<array{0: HarmCause, 1: int, 2: int}>  $hazards
     * @return array{died: bool, injuries: string}
     */
    private function exposeInWeather(User $user, ?Weather $weather, array $hazards): array
    {
        $result = $this->expose($user, $hazards);

        if (! $result['died'] && $weather === Weather::Storm && $user->health <= $this->criticalHealth()) {
            app(AwardAchievement::class)->check($user, 'storm_survived');
        }

        return $result;
    }

    /**
     * The health at or below which a survivor counts as critical: the lowest health threshold in config/survival.php.
     */
    private function criticalHealth(): int
    {
        return (int) collect(config('survival.thresholds.health'))->min('at');
    }

    /**
     * Roll each hazard in turn, stopping if one of them kills the survivor.
     *
     * @param  list<array{0: HarmCause, 1: int, 2: int}>  $hazards  each cause with its chance in percent and its damage
     * @return array{died: bool, injuries: string}
     */
    private function expose(User $user, array $hazards): array
    {
        $injuries = [];

        foreach ($hazards as [$cause, $chancePercent, $damage]) {
            if ($chancePercent <= 0 || $damage <= 0 || ($chancePercent < 100 && ! Lottery::odds($chancePercent, 100)->choose())) {
                continue;
            }

            if ($this->trackSurvivalNeeds->harm($user, $damage, $cause)) {
                return ['died' => true, 'injuries' => ''];
            }

            $injuries[] = "{$cause->injuryDescription()} (-{$damage} health).";
        }

        return ['died' => false, 'injuries' => implode(' ', $injuries)];
    }
}
