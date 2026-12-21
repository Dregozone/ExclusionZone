<?php

namespace App\Actions\Game;

use App\ActivityType;
use App\Models\ActivityEvent;
use App\Models\BossContract;
use App\Models\City;
use App\Models\CityAction;
use App\Models\Item;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserWork;
use App\Weather;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class StartUserWork
{
    public function __construct(
        public PerformCityAction $performCityAction,
        public TravelToCity $travelToCity,
        public FeedBrainScorcher $feedBrainScorcher,
        public CalculateWorkDuration $calculateWorkDuration,
        public TrackSurvivalNeeds $trackSurvivalNeeds,
        public FightEnemy $fightEnemy,
        public StudyAtLibrary $studyAtLibrary,
    ) {}

    /**
     * Start a city action's work loop. With a boss contract, the loop fights that boss instead of whatever enemy turns up.
     *
     * @throws AuthorizationException
     */
    public function forCityAction(User $user, CityAction $action, ?BossContract $bossContract = null): UserWork
    {
        $user->loadMissing('location.city', 'skills.skill');

        $this->ensureNoActiveWork($user);
        $this->ensureNotHeldByTrouble($user);
        $this->trackSurvivalNeeds->rest($user);

        $skillProgress = $this->performCityAction->authorize($user, $action);
        $enemy = $bossContract?->enemy ?? $this->fightEnemy->chooseEnemy($action);

        if ($enemy !== null) {
            $this->fightEnemy->authorize($user);
        }

        $work = $this->createWork($user, [
            'work_type' => 'city_action',
            'city_action_id' => $action->id,
            'origin_city_id' => $action->city_id,
            'destination_city_id' => null,
            'skill_key' => $action->skill_key,
            'duration_seconds' => app(GuideFirstDay::class)->boostFirstCycle($user, $this->calculateWorkDuration->forCityAction($user, $action, $skillProgress)),
            'weather' => $this->calculateWorkDuration->currentWeather($user),
            'enemy_id' => $enemy?->id,
            'enemy_health' => $bossContract?->health ?? $enemy?->health,
            'boss_contract_id' => $bossContract?->id,
        ]);

        ActivityEvent::record($user, ActivityType::LoopStarted, $action->id);
        app(GuideFirstDay::class)->record($user, 'start_loop');

        return $work;
    }

    /**
     * Set off for the destination, through each stop in $viaCityIds first. Only the first leg is timed
     * now; each later leg starts when the one before it arrives.
     *
     * @param  list<int>  $viaCityIds
     *
     * @throws AuthorizationException
     */
    public function forTravel(User $user, City $destination, array $viaCityIds = []): UserWork
    {
        $user->loadMissing('location.city');

        $this->ensureNoActiveWork($user);
        $this->ensureNotHeldByTrouble($user);
        $this->trackSurvivalNeeds->rest($user);

        $route = [...$viaCityIds, $destination->id];
        $this->travelToCity->authorizeRoute($user, $route);

        $firstStop = $route[0] === $destination->id ? $destination : City::query()->findOrFail($route[0]);

        return $this->createWork($user, [
            'work_type' => 'travel',
            'city_action_id' => null,
            'origin_city_id' => $user->location?->city_id,
            'destination_city_id' => $firstStop->id,
            'queued_city_ids' => array_slice($route, 1),
            'skill_key' => null,
            'duration_seconds' => $this->calculateWorkDuration->forTravel($user, $firstStop),
            'weather' => $this->calculateWorkDuration->currentWeather($user),
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function forBrainScorcher(User $user, Item $item, int $quantity): UserWork
    {
        $user->loadMissing('location.city');

        $this->ensureNoActiveWork($user);
        $this->ensureNotHeldByTrouble($user);
        $this->trackSurvivalNeeds->rest($user);
        $this->feedBrainScorcher->authorize($user, $item, $quantity);

        return $this->createWork($user, [
            'work_type' => 'brain_scorcher',
            'city_action_id' => null,
            'origin_city_id' => $user->location?->city_id,
            'destination_city_id' => null,
            'offered_item_id' => $item->id,
            'offered_quantity' => $quantity,
            'skill_key' => null,
            'duration_seconds' => $this->calculateWorkDuration->forBrainScorcher($user),
            'weather' => $this->calculateWorkDuration->currentWeather($user),
        ]);
    }

    /**
     * Take a lesson at the library. The payment stays in the pack until the lesson ends.
     *
     * @throws AuthorizationException
     */
    public function forLesson(User $user, Skill $skill, Item $item, int $quantity): UserWork
    {
        $user->loadMissing('location.city');

        $this->ensureNoActiveWork($user);
        $this->ensureNotHeldByTrouble($user);
        $this->trackSurvivalNeeds->rest($user);
        $this->studyAtLibrary->authorize($user, $skill, $item, $quantity);

        return $this->createWork($user, [
            'work_type' => 'lesson',
            'city_action_id' => null,
            'origin_city_id' => $user->location?->city_id,
            'destination_city_id' => null,
            'offered_item_id' => $item->id,
            'offered_quantity' => $quantity,
            'skill_key' => $skill->key,
            'duration_seconds' => $this->calculateWorkDuration->forLesson($user, $this->studyAtLibrary->experienceFor($item, $quantity)),
            'weather' => $this->calculateWorkDuration->currentWeather($user),
        ]);
    }

    /**
     * Run from trouble back to the city the survivor came from. The trip takes the normal travel
     * time and cannot be canceled once started.
     *
     * @throws AuthorizationException
     */
    public function forRetreat(User $user, City $origin): UserWork
    {
        $user->loadMissing('location.city');

        $this->ensureNoActiveWork($user);
        $this->trackSurvivalNeeds->rest($user);
        $this->travelToCity->authorize($user, $origin);

        return $this->createWork($user, [
            'work_type' => 'travel',
            'city_action_id' => null,
            'origin_city_id' => $user->location?->city_id,
            'destination_city_id' => $origin->id,
            'is_retreat' => true,
            'skill_key' => null,
            'duration_seconds' => $this->calculateWorkDuration->forTravel($user, $origin),
            'weather' => $this->calculateWorkDuration->currentWeather($user),
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    private function ensureNotHeldByTrouble(User $user): void
    {
        if ($user->troubleEncounter()->exists()) {
            throw new AuthorizationException('Trouble is blocking your way. Deal with it before doing anything else here.');
        }
    }

    /**
     * One piece of work at a time, and none while the survivor is still recovering from a death.
     *
     * @throws AuthorizationException
     */
    private function ensureNoActiveWork(User $user): void
    {
        if ($user->activeWork()->exists()) {
            throw new AuthorizationException('Finish or cancel your current work before starting something new.');
        }

        $recoveryRestriction = $user->recoveryRestriction();

        if ($recoveryRestriction !== null) {
            throw new AuthorizationException($recoveryRestriction);
        }
    }

    /**
     * @param  array{work_type:string,city_action_id:?int,origin_city_id:?int,destination_city_id:?int,queued_city_ids?:list<int>,is_retreat?:bool,offered_item_id?:int,offered_quantity?:int,skill_key:?string,duration_seconds:int,weather:Weather,enemy_id?:?int,enemy_health?:?int,boss_contract_id?:?int}  $attributes
     *
     * @throws AuthorizationException
     */
    private function createWork(User $user, array $attributes): UserWork
    {
        try {
            return DB::transaction(function () use ($user, $attributes): UserWork {
                if (UserWork::query()->whereBelongsTo($user)->lockForUpdate()->exists()) {
                    throw new AuthorizationException('Finish or cancel your current work before starting something new.');
                }

                $user->forceFill(['last_work_report' => null])->save();

                return UserWork::query()->create([
                    'user_id' => $user->id,
                    ...$attributes,
                    'available_at' => now()->addSeconds($attributes['duration_seconds']),
                ]);
            });
        } catch (QueryException $exception) {
            if (UserWork::query()->whereBelongsTo($user)->exists()) {
                throw new AuthorizationException('Finish or cancel your current work before starting something new.', 0, $exception);
            }

            throw $exception;
        }
    }
}
