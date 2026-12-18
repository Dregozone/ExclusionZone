<?php

use App\Actions\Game\AwardAchievement;
use App\Actions\Game\ExposeToHazards;
use App\Actions\Game\TrackPdaAlerts;
use App\Events\SurvivorDied;
use App\HarmCause;
use App\Livewire\RadioChat;
use App\Livewire\Settings\Profile;
use App\Models\Achievement;
use App\Models\City;
use App\Models\CityVisit;
use App\Models\Enemy;
use App\Models\Item;
use App\Models\RadioMessage;
use App\Models\User;
use App\Weather;
use Livewire\Livewire;

function achievementKeysOf(User $user): array
{
    return $user->achievements()->pluck('key')->all();
}

test('reaching level 10 in a skill unlocks the first skill achievement once', function () {
    useLinearXpCurve();
    $user = User::factory()->create();
    $cooking = $user->skills()->whereRelation('skill', 'key', 'cooking')->firstOrFail();

    $cooking->gainExperience(100 * array_sum(range(1, 9)));

    expect($cooking->fresh()->level)->toBe(10)
        ->and(achievementKeysOf($user))->toContain('skill_level_10')
        ->and(achievementKeysOf($user))->not->toContain('skill_level_25');

    $cooking->fresh()->gainExperience(1000);
    expect($user->achievements()->where('key', 'skill_level_10')->count())->toBe(1);
});

test('awarding is idempotent', function () {
    $user = User::factory()->create();
    $achievement = Achievement::query()->where('key', 'back_from_the_dead')->firstOrFail();
    $awardAchievement = app(AwardAchievement::class);

    expect($awardAchievement->award($user, $achievement))->toBeTrue()
        ->and($awardAchievement->award($user, $achievement))->toBeFalse()
        ->and($awardAchievement->check($user, 'revived'))->toBe([])
        ->and($user->achievements()->count())->toBe(1);
});

test('visiting every city on a continent unlocks its travel achievement', function () {
    $user = User::factory()->create();
    $awardAchievement = app(AwardAchievement::class);
    $oceania = City::query()->whereRelation('country', 'continent', 'Oceania')->pluck('id');

    expect($oceania)->not->toBeEmpty();

    $oceania->slice(1)->each(fn (int $cityId) => CityVisit::query()->firstOrCreate(['user_id' => $user->id, 'city_id' => $cityId]));
    $awardAchievement->check($user, 'continent_visited');
    expect(achievementKeysOf($user))->not->toContain('visit_continent_oceania');

    CityVisit::query()->firstOrCreate(['user_id' => $user->id, 'city_id' => $oceania->first()]);
    $awardAchievement->check($user, 'continent_visited');
    expect(achievementKeysOf($user))->toContain('visit_continent_oceania')
        ->and(achievementKeysOf($user))->not->toContain('visit_every_city');
});

test('dying and being carried to safety unlocks a hidden achievement with a title', function () {
    $user = User::factory()->create(['health' => 5]);

    SurvivorDied::dispatch($user, HarmCause::Combat);

    expect(achievementKeysOf($user))->toContain('back_from_the_dead')
        ->and($user->fresh()->earnedTitles())->toContain('Revenant');
});

test('coming through a storm at critical health unlocks an achievement', function () {
    $user = User::factory()->create(['health' => 8]);
    $city = $user->location->city;
    $city->update(['radiation_damage' => 0]);
    config(['survival.environment.storm_harm_chance_pct' => 0]);

    app(ExposeToHazards::class)->afterTravelLeg($user, $city->fresh(), Weather::Clear);
    expect(achievementKeysOf($user))->not->toContain('storm_survivor');

    app(ExposeToHazards::class)->afterTravelLeg($user, $city->fresh(), Weather::Storm);
    expect(achievementKeysOf($user))->toContain('storm_survivor');
});

test('earning scrip at bazaars unlocks the economy achievements', function () {
    $user = User::factory()->create();
    $location = $user->location;
    $tradePost = City::query()->where('has_trade_post', true)->firstOrFail();
    $location->update(['city_id' => $tradePost->id, 'country_id' => $tradePost->country_id]);
    $item = Item::query()->where('key', 'scrap_metal')->firstOrFail();
    $item->update(['base_price' => 1000]);
    $user->inventoryItems()->create(['item_id' => $item->id, 'quantity' => 5]);

    $this->actingAs($user)->post(route('bazaar.sell'), ['item_id' => $item->id, 'quantity' => 5]);

    expect($user->fresh()->bazaar_scrip_earned)->toBeGreaterThanOrEqual(1000)
        ->and(achievementKeysOf($user))->toContain('bazaar_1000');
});

test('the city menu toasts each new achievement once and the PDA lists locked, unlocked and hidden ones', function () {
    $user = User::factory()->create();
    app(AwardAchievement::class)->award($user, Achievement::query()->where('key', 'skill_level_10')->firstOrFail());

    expect(app(TrackPdaAlerts::class)->counts($user)['achievements'])->toBe(1);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Achievement unlocked')
        ->assertSee('Journeyman')
        ->assertSee('data-test="pda-tab-achievements"', false)
        ->assertSee('data-test="pda-panel-achievements"', false);

    $this->get(route('pda-tabs.show', 'achievements'))
        ->assertOk()
        ->assertSee('data-test="achievement-skill_level_10" data-unlocked="true"', false)
        ->assertSee('data-test="achievement-skill_level_25" data-unlocked="false"', false)
        ->assertSee('Reach level 25 in any skill.')
        ->assertDontSee('Collapse in the Zone and be carried back to safety.')
        ->assertSee('???');

    $this->get(route('dashboard'))->assertDontSee('Achievement unlocked');

    $this->post(route('pda-alerts.seen', 'achievements'))->assertNoContent();
    expect(app(TrackPdaAlerts::class)->counts($user->fresh())['achievements'])->toBe(0);

    // One unlocked after they were last seen counts again
    $this->travel(1)->minute();
    app(AwardAchievement::class)->award($user, Achievement::query()->where('key', 'visit_every_city')->firstOrFail());
    expect(app(TrackPdaAlerts::class)->counts($user->fresh())['achievements'])->toBe(1);
});

test('a title from an achievement can be picked and shows in radio and high scores', function () {
    $user = User::factory()->create(['name' => 'Kestrel']);
    app(AwardAchievement::class)->award($user, Achievement::query()->where('key', 'visit_every_city')->firstOrFail());

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('displayTitle', 'Cartographer')
        ->call('updateDisplayTitle')
        ->assertHasNoErrors();

    expect($user->fresh()->display_title)->toBe('Cartographer');

    RadioMessage::factory()->create(['user_id' => $user->id, 'body' => 'Mapped it all']);

    Livewire::actingAs(User::factory()->create())
        ->test(RadioChat::class)
        ->assertSeeInOrder(['Kestrel', 'Cartographer', 'Mapped it all']);

    $this->actingAs($user)->get(route('high-scores', ['board' => 'total']))
        ->assertOk()
        ->assertSee('data-test="high-score-title"', false)
        ->assertSee('Cartographer');
});

test('a title from an achievement not earned cannot be picked', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Profile::class)
        ->set('displayTitle', 'Cartographer')
        ->call('updateDisplayTitle')
        ->assertHasErrors('displayTitle');
});

test('the seed migration lists achievements across every category', function () {
    expect(Achievement::query()->distinct()->pluck('category')->sort()->values()->all())
        ->toBe(['combat', 'economy', 'quests', 'skills', 'survival', 'travel'])
        ->and(Achievement::query()->where('category', 'combat')->count())->toBe(Enemy::query()->count());
});
