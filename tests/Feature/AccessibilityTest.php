<?php

use App\Livewire\RadioChat;
use App\Models\User;
use Livewire\Livewire;

test('every PDA tab names the panel it controls and each panel is labelled by its tab', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();

    foreach (['skills', 'pack', 'gear', 'bazaar', 'radio', 'trade', 'contracts', 'achievements', 'premium'] as $tab) {
        $response
            ->assertSee('id="pda-tab-'.$tab.'" aria-controls="pda-panel-'.$tab.'"', false)
            ->assertSee('role="tabpanel" id="pda-panel-'.$tab.'" aria-labelledby="pda-tab-'.$tab.'"', false);
    }
});

test('condition meters read out their state in words, and show it when it is not fine', function () {
    $user = User::factory()->create(['hunger' => 100]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('role="meter"', false)
        ->assertSeeInOrder(['data-test="condition-hunger"', 'aria-valuetext="100', 'data-test="meter-status"'], false)
        ->assertSeeInOrder(['data-test="condition-health"', 'aria-valuetext="100, Healthy"'], false);
});

test('toasts are announced through a live region', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertSee('data-test="toast-announcer"', false)
        ->assertSee('x-on:toast-show.document', false);

    $this->get(route('home'))->assertSee('data-test="toast-announcer"', false);
});

test('new radio messages arrive in a focusable live log', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(RadioChat::class)
        ->assertSeeHtml('id="radio-log"')
        ->assertSeeHtml('role="log"')
        ->assertSeeHtml('aria-live="polite"');
});

test('the city menu and the landing page each have one main landmark', function () {
    $this->get(route('home'))->assertSee('<main id="main-content">', false);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertSee('id="main-content" role="main"', false);
});
