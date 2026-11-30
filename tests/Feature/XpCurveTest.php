<?php

use App\Livewire\RadioChat;
use App\Livewire\Settings\Profile;
use App\Models\RadioMessage;
use App\Models\User;
use App\Models\UserSkill;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('the curve keeps early levels quick and makes level 50 a long haul', function () {
    expect(UserSkill::experienceForLevel(1))->toBe(25)
        ->and(UserSkill::experienceForLevel(10))->toBe(1116)
        ->and(UserSkill::experienceForLevel(50))->toBe(15894);

    foreach (range(1, 99) as $level) {
        expect(UserSkill::experienceForLevel($level + 1))->toBeGreaterThan(UserSkill::experienceForLevel($level));
    }

    $oldTotal = fn (int $level): int => intdiv(100 * $level * ($level - 1), 2);

    expect(UserSkill::totalExperienceForLevel(10))->toBeLessThanOrEqual($oldTotal(10))
        ->and(UserSkill::totalExperienceForLevel(50))->toBeGreaterThan(2 * $oldTotal(50))
        ->and(UserSkill::totalExperienceForLevel(1))->toBe(0)
        ->and(UserSkill::totalExperienceForLevel(3))->toBe(UserSkill::experienceForLevel(1) + UserSkill::experienceForLevel(2));
});

test('levels belong to the spec tiers', function (int $level, string $tier) {
    expect(UserSkill::tierForLevel($level))->toBe($tier);
})->with([
    [1, 'Novice'], [9, 'Novice'], [10, 'Trained'], [24, 'Trained'], [25, 'Veteran'], [49, 'Veteran'], [50, 'Expert'], [80, 'Expert'],
]);

test('reaching a tier milestone announces it on the radio and toasts the survivor once', function () {
    $user = User::factory()->create(['name' => 'Oksana']);
    $skill = $user->skills()->with('skill')->firstOrFail();
    $skill->update(['level' => 9, 'xp' => 0]);

    $skill->gainExperience(UserSkill::experienceForLevel(9));

    $announcement = RadioMessage::query()->where('is_announcement', true)->sole();
    $title = "Trained {$skill->skill->display_name}";

    expect($announcement->user_id)->toBe($user->id)
        ->and($announcement->body)->toBe("reached {$title}.")
        ->and($user->fresh()->milestone_report)->toContain($title);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Milestone reached')
        ->assertSee($title);

    expect($user->fresh()->milestone_report)->toBeNull();

    Livewire::actingAs($user)->test(RadioChat::class)
        ->assertSee('data-test="radio-announcement"', false)
        ->assertSee("Oksana reached {$title}.");
});

test('crossing several tiers at once announces each, and ordinary level-ups announce nothing', function () {
    $user = User::factory()->create();
    $skill = $user->skills()->firstOrFail();

    $skill->gainExperience(UserSkill::experienceForLevel(1));
    expect(RadioMessage::query()->count())->toBe(0);

    $skill->update(['level' => 9, 'xp' => 0]);
    $skill->gainExperience(UserSkill::totalExperienceForLevel(26) - UserSkill::totalExperienceForLevel(9));

    expect($skill->fresh()->level)->toBe(26)
        ->and(RadioMessage::query()->where('is_announcement', true)->pluck('body')->map(fn (string $body): string => strtok($body, ' ').' '.strtok(' '))->all())
        ->toBe(['reached Trained', 'reached Veteran']);
});

test('survivors can display only titles they have earned', function () {
    $user = User::factory()->create();
    $skill = $user->skills()->with('skill')->firstOrFail();
    $skill->update(['level' => 27]);
    $name = $skill->skill->display_name;

    expect($user->earnedTitles())->toBe(["Veteran {$name}", "Trained {$name}"]);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('displayTitle', "Expert {$name}")
        ->call('updateDisplayTitle')
        ->assertHasErrors('displayTitle')
        ->set('displayTitle', "Veteran {$name}")
        ->call('updateDisplayTitle')
        ->assertHasNoErrors();

    expect($user->fresh()->display_title)->toBe("Veteran {$name}");

    RadioMessage::query()->create(['user_id' => $user->id, 'body' => 'Evening, Zone.']);

    Livewire::actingAs($user)->test(RadioChat::class)
        ->assertSee('data-test="radio-title"', false)
        ->assertSee("Veteran {$name}");
});

test('the curve migration keeps every level and how far through it each survivor was', function () {
    $migration = require database_path('migrations/2026_11_29_213343_rework_xp_curve_and_add_skill_milestones.php');
    $migration->down();

    $user = User::factory()->create();
    $rows = $user->skills()->orderBy('id')->take(3)->get();
    $old = [[1, 50], [10, 999], [30, 0]];

    foreach ($rows as $index => $row) {
        DB::table('user_skills')->where('id', $row->id)->update(['level' => $old[$index][0], 'xp' => $old[$index][1]]);
    }

    $migration->up();

    foreach ($rows as $index => $row) {
        [$level, $xp] = $old[$index];
        $converted = DB::table('user_skills')->find($row->id);
        $newNeeded = UserSkill::experienceForLevel($level);

        // Same fraction of the level as before, rounded down to whole XP.
        expect((int) $converted->level)->toBe($level)
            ->and((int) $converted->xp)->toBe((int) floor($xp / ($level * 100) * $newNeeded))
            ->and((int) $converted->xp)->toBeLessThan($newNeeded);
    }
});
