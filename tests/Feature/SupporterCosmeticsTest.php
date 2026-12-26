<?php

use App\Livewire\RadioChat;
use App\Models\PremiumCosmetic;
use App\Models\RadioMessage;
use App\Models\User;
use Livewire\Livewire;

function cosmeticId(string $name): int
{
    return PremiumCosmetic::query()->where('name', $name)->sole()->id;
}

test('only cosmetics the survivor owns can be equipped', function () {
    $supporter = User::factory()->premium()->create();

    $this->actingAs($supporter)->post(route('cosmetics.store'), ['premium_cosmetic_id' => cosmeticId('Founder Seal')])
        ->assertSessionHas('toast.text', 'You have not unlocked that cosmetic.');
    expect($supporter->cosmeticLoadout()->value('profile_flair_id'))->toBeNull();
});

test('a PDA skin dresses the PDA and can be taken off', function () {
    $supporter = User::factory()->premium()->create();

    $this->actingAs($supporter)->post(route('cosmetics.store'), ['premium_cosmetic_id' => cosmeticId('Rust Belt PDA')]);
    $this->get(route('dashboard'))->assertSee('data-pda-skin="rust-belt-pda"', false);

    $this->delete(route('cosmetics.destroy', 'pda_skin'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertDontSee('data-pda-skin', false);
});

test('a supporter saves a look and puts it back on, even after lapsing', function () {
    $supporter = User::factory()->premium()->create();
    $this->actingAs($supporter)->post(route('cosmetics.store'), ['premium_cosmetic_id' => cosmeticId('Retro CRT Theme')]);
    $this->post(route('cosmetic-presets.save', 2))->assertRedirect(route('dashboard'));
    $this->delete(route('cosmetics.destroy', 'ui_theme'));
    $supporter->forceFill(['premium_active' => false])->save();

    $this->get(route('pda-tabs.show', 'premium'))->assertSee('Look 2')->assertSee('Wear');
    $this->post(route('cosmetic-presets.wear', 2));
    expect($supporter->cosmeticLoadout()->value('ui_theme_id'))->toBe(cosmeticId('Retro CRT Theme'));

    $this->post(route('cosmetic-presets.save', 1))->assertSessionHas('toast.variant', 'danger');
    $this->post(route('cosmetic-presets.wear', 3))->assertSessionHas('toast.text', 'You have not saved a look there yet.');
    $this->post('/dashboard/cosmetic-presets/4/save')->assertNotFound();
});

test('a supporter sends an emote on the radio', function () {
    $supporter = User::factory()->premium()->create(['name' => 'Sasha']);

    Livewire::actingAs($supporter)->test(RadioChat::class)
        ->assertSee('Geiger Tap')
        ->set('message', 'half typed')
        ->call('sendEmote', cosmeticId('Geiger Tap'))
        ->assertHasNoErrors()
        ->assertSet('message', 'half typed')
        ->assertSee('* Sasha taps their Geiger counter. It ticks back. *');

    expect(RadioMessage::query()->sole()->premium_cosmetic_id)->toBe(cosmeticId('Geiger Tap'));
});

test('an emote is refused without owning it, for a cosmetic that is not an emote, and while muted', function () {
    $regular = User::factory()->create();
    Livewire::actingAs($regular)->test(RadioChat::class)
        ->assertDontSee('Geiger Tap')
        ->call('sendEmote', cosmeticId('Geiger Tap'))
        ->assertHasErrors('message');

    $supporter = User::factory()->premium()->create();
    Livewire::actingAs($supporter)->test(RadioChat::class)
        ->call('sendEmote', cosmeticId('Retro CRT Theme'))
        ->assertHasErrors('message');

    $supporter->activeMutes()->create(['moderator_user_id' => User::factory()->admin()->create()->id, 'reason' => 'Spam', 'starts_at' => now(), 'ends_at' => now()->addHour()]);
    Livewire::actingAs($supporter)->test(RadioChat::class)
        ->call('sendEmote', cosmeticId('Geiger Tap'))
        ->assertHasErrors('message');

    expect(RadioMessage::query()->exists())->toBeFalse();
});
