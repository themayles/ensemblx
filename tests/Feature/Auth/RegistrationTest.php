<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;

uses(RefreshDatabase::class);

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
        'ensemble_name' => 'Riverside Brass Band',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('registering creates the ensemble with the new user as its admin', function () {
    $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'ensemble_name' => 'Riverside Brass Band',
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'test@example.com')->sole();
    $ensemble = Ensemble::where('name', 'Riverside Brass Band')->sole();

    $membership = $user->ensembles()->sole()->membership;

    expect($membership->ensemble_id)->toBe($ensemble->id)
        ->and($membership->seclevel)->toBe(SecLevel::Admin)
        ->and($membership->is_committee)->toBeFalse()
        ->and($user->is_super_admin)->toBeFalse();
});

test('ensemble name is required to register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('ensemble_name');

    $this->assertGuest();
    expect(User::count())->toBe(0)
        ->and(Ensemble::count())->toBe(0);
});

test('ensemble name may not exceed 255 characters', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'ensemble_name' => str_repeat('a', 256),
    ]);

    $response->assertSessionHasErrors('ensemble_name');
    expect(Ensemble::count())->toBe(0);
});

test('registration screen asks for the ensemble name', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('name="ensemble_name"', false);
});
