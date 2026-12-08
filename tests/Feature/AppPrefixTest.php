<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('logged in pages live under /app', function () {
    expect(route('dashboard', absolute: false))->toBe('/app/dashboard')
        ->and(route('profile.edit', absolute: false))->toBe('/app/settings/profile')
        ->and(route('appearance.edit', absolute: false))->toBe('/app/settings/appearance')
        ->and(route('security.edit', absolute: false))->toBe('/app/settings/security');
});

test('the root stays the public welcome page', function () {
    expect(route('home', absolute: false))->toBe('/');

    $this->get('/')->assertOk();
});

test('the old addresses outside /app are gone', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/dashboard')->assertNotFound();
    $this->get('/settings/profile')->assertNotFound();
});

test('/app takes you to your home', function () {
    $this->get('/app')->assertRedirect('/app/dashboard');
});

test('/app/settings takes you to your name and email', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app/settings')
        ->assertRedirect('/app/settings/profile');
});

test('after logging in you land on /app/dashboard', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/app/dashboard');
});
