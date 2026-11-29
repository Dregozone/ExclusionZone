<?php

use App\Actions\Game\EquipPremiumCosmetic;
use App\Livewire\RadioChat;
use App\Models\PremiumCosmetic;
use App\Models\RadioMessage;
use App\Models\User;
use Livewire\Livewire;

function equip(User $user, string $cosmeticName): void
{
    app(EquipPremiumCosmetic::class)($user, PremiumCosmetic::query()->where('name', $cosmeticName)->firstOrFail());
}

test('an equipped ui theme puts its class on the signed-in layout', function () {
    $premium = User::factory()->premium()->create();
    equip($premium, 'Retro CRT Theme');

    $this->actingAs($premium)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('ez-theme-retro-crt-theme', false)
        ->assertSee('data-ez-theme="retro-crt-theme"', false);
});

test('a lapsed premium survivor loses their theme, outfit and flair', function () {
    $lapsed = User::factory()->premium()->create();
    equip($lapsed, 'Dark Ash Theme');
    equip($lapsed, 'Wasteland Ranger Set');
    equip($lapsed, 'Animated Nameplate');
    $lapsed->forceFill(['premium_active' => false])->save();

    $this->actingAs($lapsed)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('ez-theme-dark-ash-theme', false)
        ->assertDontSee('data-test="outfit-badge"', false)
        ->assertDontSee('ez-flair-animated-nameplate', false);
});

test('an equipped outfit shows on the city menu survivor panel', function () {
    $premium = User::factory()->premium()->create();
    equip($premium, 'Neon Hazmat Variant');

    $this->actingAs($premium)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="outfit-badge"', false)
        ->assertSee('ez-outfit-neon-hazmat-variant', false);
});

test('flair renders in radio for a premium sender and not for a non-premium one', function () {
    $premium = User::factory()->premium()->create(['name' => 'Shiny Sasha']);
    equip($premium, 'Animated Nameplate');

    $plain = User::factory()->create(['name' => 'Plain Pavel']);
    $plain->cosmeticLoadout()->updateOrCreate(['user_id' => $plain->id], [
        'profile_flair_id' => PremiumCosmetic::query()->where('name', 'Animated Nameplate')->value('id'),
    ]);

    RadioMessage::query()->create(['user_id' => $premium->id, 'body' => 'Glowing tonight']);
    RadioMessage::query()->create(['user_id' => $plain->id, 'body' => 'Just me']);

    $html = Livewire::actingAs($plain)->test(RadioChat::class)->html();

    expect($html)->toMatch('/ez-flair-animated-nameplate[^>]*>Shiny Sasha</')
        ->and(substr_count($html, 'ez-flair-animated-nameplate'))->toBe(1)
        ->and($html)->toContain('Plain Pavel');
});

test('staff without premium do not show cosmetics', function () {
    $admin = User::factory()->asRole('admin')->create();
    $admin->cosmeticLoadout()->updateOrCreate(['user_id' => $admin->id], [
        'ui_theme_id' => PremiumCosmetic::query()->where('name', 'Retro CRT Theme')->value('id'),
    ]);

    expect($admin->fresh()->equippedCosmetic('uiTheme'))->toBeNull();
});
