<?php

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('logged in pages live under /app', function () {
    $ensemble = Ensemble::factory()->create();

    expect(route('dashboard', absolute: false))->toBe('/app/dashboard')
        ->and(route('profile.edit', absolute: false))->toBe('/app/settings/profile')
        ->and(route('security.edit', absolute: false))->toBe('/app/settings/security')
        ->and(route('appearance.edit', absolute: false))->toBe('/app/settings/appearance')
        ->and(route('ensembles.admin.index', $ensemble, absolute: false))->toBe("/app/ensembles/{$ensemble->id}/admin")
        ->and(route('ensembles.admin.members', $ensemble, absolute: false))->toBe("/app/ensembles/{$ensemble->id}/admin/members")
        ->and(route('ensembles.admin.members.show', [$ensemble, 7], absolute: false))->toBe("/app/ensembles/{$ensemble->id}/admin/members/7")
        ->and(route('ensembles.admin.members.invite', $ensemble, absolute: false))->toBe("/app/ensembles/{$ensemble->id}/admin/members/invite");
});

test('public and auth pages stay at the root', function () {
    expect(route('home', absolute: false))->toBe('/')
        ->and(route('login', absolute: false))->toBe('/login')
        ->and(route('register', absolute: false))->toBe('/register')
        ->and(route('password.request', absolute: false))->toBe('/forgot-password')
        ->and(route('verification.notice', absolute: false))->toBe('/email/verify')
        ->and(route('invitations.accept', 'abc', absolute: false))->toBe('/invitations/abc');
});

test('the old root dashboard path is gone', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertNotFound();
});

test('/app sends a logged in user to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app')
        ->assertRedirect('/app/dashboard');
});

test('/app/settings sends a logged in user to their profile', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app/settings')
        ->assertRedirect('/app/settings/profile');
});

test('login sends the user to the dashboard under /app', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/app/dashboard');
});
