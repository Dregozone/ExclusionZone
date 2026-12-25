<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::query()
        ->with('role.tasks:id,key')
        ->where('email', 'test@example.com')
        ->firstOrFail();

    expect($user->role?->key)->toBe('user')
        ->and($user->canPerformTask('city_action_perform'))->toBeTrue();
});

test('sign-ups from one address are throttled', function () {
    foreach (range(1, 6) as $attempt) {
        $this->post(route('register.store'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
    }

    $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertTooManyRequests();

    expect(User::query()->where('email', 'test@example.com')->exists())->toBeFalse();

    $this->get(route('register'))->assertOk();
});
