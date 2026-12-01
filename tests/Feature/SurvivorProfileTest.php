<?php

use App\Livewire\RadioChat;
use App\Livewire\Settings\Profile;
use App\Models\City;
use App\Models\RadioMessage;
use App\Models\Skill;
use App\Models\SkillXpGain;
use App\Models\User;
use App\Models\UserSkill;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function setTotalLevel(User $user, int $levelEach): void
{
    UserSkill::query()->where('user_id', $user->id)->update(['level' => $levelEach, 'xp' => 0]);
}

test('profiles are for signed-in survivors only', function () {
    $this->get(route('survivors.show', User::factory()->create()))->assertRedirect(route('login'));
});

test('a profile shows name, join date, total level and skills, but never the email', function () {
    $survivor = User::factory()->create(['name' => 'Dina Ash', 'email' => 'dina-secret@example.test', 'created_at' => '2026-03-04 10:00:00']);
    setTotalLevel($survivor, 2);

    $this->actingAs(User::factory()->create())
        ->get(route('survivors.show', $survivor))
        ->assertOk()
        ->assertSee('Dina Ash')
        ->assertSee('In the Zone since March 2026')
        ->assertSee((string) (2 * Skill::query()->count()))
        ->assertSee(Skill::query()->value('display_name'))
        ->assertDontSee('dina-secret@example.test');
});

test('the current city shows only when the survivor opts in', function () {
    $survivor = User::factory()->create();
    $city = $survivor->location->city->city;
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->get(route('survivors.show', $survivor))->assertDontSee('data-test="profile-city"', false);

    Livewire::actingAs($survivor)->test(Profile::class)->set('showCityOnProfile', true);

    expect($survivor->fresh()->show_city_on_profile)->toBeTrue();

    $this->actingAs($viewer)->get(route('survivors.show', $survivor))
        ->assertSee('data-test="profile-city"', false)
        ->assertSee("now in {$city}");
});

test('names in the radio link to profiles', function () {
    $sender = User::factory()->create(['name' => 'Linked Lena']);
    RadioMessage::query()->create(['user_id' => $sender->id, 'body' => 'Hello']);

    Livewire::actingAs(User::factory()->create())->test(RadioChat::class)
        ->assertSee(route('survivors.show', $sender), false);
});

test('total level ranking orders survivors and highlights the viewer', function () {
    $top = User::factory()->create(['name' => 'Peak Petra']);
    $viewer = User::factory()->create(['name' => 'Middle Max']);
    $low = User::factory()->create(['name' => 'Low Lars']);
    setTotalLevel($top, 10);
    setTotalLevel($viewer, 5);
    setTotalLevel($low, 2);

    $this->actingAs($viewer)->get(route('high-scores', ['board' => 'total']))
        ->assertOk()
        ->assertSeeInOrder(['Peak Petra', 'Middle Max', 'Low Lars'])
        ->assertSee('data-test="my-row"', false)
        ->assertSee('Your rank: <span class="text-ez-signal">#2</span>', false)
        ->assertSee(route('survivors.show', $top), false);
});

test('weekly XP counts only gains since Monday, overall and per skill', function () {
    Carbon::setTestNow('2026-11-26 12:00:00'); // a Thursday
    $skills = Skill::query()->orderBy('id')->take(2)->get();
    $fast = User::factory()->create(['name' => 'Fast Fedir']);
    $steady = User::factory()->create(['name' => 'Steady Sofia']);

    SkillXpGain::factory()->create(['user_id' => $fast->id, 'skill_id' => $skills[0]->id, 'xp' => 300]);
    SkillXpGain::factory()->create(['user_id' => $steady->id, 'skill_id' => $skills[1]->id, 'xp' => 500]);
    SkillXpGain::factory()->create(['user_id' => $fast->id, 'skill_id' => $skills[0]->id, 'xp' => 9000])
        ->forceFill(['created_at' => '2026-11-22 12:00:00'])->save(); // last Sunday

    $this->get(route('high-scores', ['board' => 'weekly']))
        ->assertSeeInOrder(['Steady Sofia', '500', 'Fast Fedir', '300'])
        ->assertDontSee('9,300');

    $this->get(route('high-scores', ['board' => 'weekly', 'skill' => $skills[0]->id]))
        ->assertSee('Fast Fedir')
        ->assertDontSee('Steady Sofia');

    Carbon::setTestNow();
});

test('gaining XP is logged for the weekly board', function () {
    $user = User::factory()->create();
    $userSkill = $user->skills()->firstOrFail();

    $userSkill->gainExperience(40);

    expect(SkillXpGain::query()->where('user_id', $user->id)->where('skill_id', $userSkill->skill_id)->sum('xp'))->toBe(40);
});

test('the city board ranks only survivors standing in that city', function () {
    $warsaw = City::query()->where('city', 'Warsaw')->firstOrFail();
    $here = User::factory()->create(['name' => 'Warsaw Wanda']);
    $here->location()->update(['city_id' => $warsaw->id, 'country_id' => $warsaw->country_id]);
    User::factory()->create(['name' => 'Kyiv Kostya']);

    $this->get(route('high-scores', ['board' => 'city', 'city' => $warsaw->id]))
        ->assertSee('Warsaw Wanda')
        ->assertDontSee('Kyiv Kostya');
});

test('ranked boards paginate', function () {
    User::factory()->count(27)->create();

    $this->get(route('high-scores', ['board' => 'total']))->assertSee('#25')->assertDontSee('#26');
    $this->get(route('high-scores', ['board' => 'total', 'page' => 2]))->assertSee('#26');
});
