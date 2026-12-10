<?php

use App\Actions\Game\BuildCityMenuData;
use App\Models\City;
use App\Models\Item;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A survivor at a busy trade post carrying some of everything, with jobs on the go.
 */
function survivorWithFullPack(): User
{
    $user = User::factory()->create(['scrip' => 500]);
    $user->location->update(['city_id' => City::query()->where('city', 'Warsaw')->value('id')]);

    Item::query()->each(fn (Item $item) => $user->inventoryItems()->create(['item_id' => $item->id, 'quantity' => 5]));
    Quest::query()->where('quest_type', 'job')->limit(4)->get()
        ->each(fn (Quest $quest) => $user->userQuests()->create(['quest_id' => $quest->id, 'status' => 'active', 'current_step_index' => 0]));

    return $user;
}

test('the city menu stays within its query budget for a survivor with a full pack', function () {
    $this->actingAs(survivorWithFullPack())->get(route('dashboard'))->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->get(route('dashboard'));

    $response->assertOk();
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(45);
});

test('the heavy PDA tabs are left out of the city menu and fetched when opened', function () {
    $this->actingAs(survivorWithFullPack())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-pda-lazy="pack"', false)
        ->assertDontSee('data-test="pack-item-borscht"', false)
        ->assertDontSee('data-test="skills-total-level"', false);

    foreach (BuildCityMenuData::LAZY_PDA_TABS as $tab) {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get(route('pda-tabs.show', $tab))->assertOk();

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(35, "The {$tab} tab went over its query budget.");
    }

    $this->get(route('pda-tabs.show', 'pack'))->assertSee('data-test="pack-item-borscht"', false);
});

test('only the lazy PDA tabs can be fetched, and only by a signed-in survivor', function () {
    $this->get(route('pda-tabs.show', 'pack'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get('/dashboard/pda/admin')
        ->assertNotFound();
});
