<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function invitation(array $attributes = [], string $token = 'plain-token'): Invitation
{
    return Invitation::factory()->withToken($token)->create($attributes);
}

test('an unknown link is not found', function () {
    $this->get(route('invitations.accept', 'nonsense'))->assertNotFound();
});

test('a new user accepts by setting a password', function () {
    $ensemble = Ensemble::factory()->create();
    invitation([
        'ensemble_id' => $ensemble->id,
        'name' => 'Jane Player',
        'email' => 'jane@example.com',
        'seclevel' => SecLevel::Moderator,
    ]);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('Jane Player')
        ->assertDontSee('Ensemble name');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $user = User::where('email', 'jane@example.com')->sole();

    expect($user->name)->toBe('Jane Player')
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($ensemble->secLevelOf($user))->toBe(SecLevel::Moderator)
        ->and($user->ensembles()->count())->toBe(1)
        ->and(Invitation::count())->toBe(0);

    $this->assertAuthenticatedAs($user);
});

test('a new user must confirm their password', function () {
    invitation(['email' => 'jane@example.com']);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'different')
        ->call('register')
        ->assertHasErrors(['password']);

    expect(User::where('email', 'jane@example.com')->exists())->toBeFalse();
});

test('an existing user who is logged out is sent to log in first', function () {
    $user = User::factory()->create();
    invitation(['email' => $user->email]);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(route('invitations.accept', 'plain-token'));
});

test('an existing user joins the ensemble at the invited security level', function () {
    $user = User::factory()->create();
    $ownEnsemble = Ensemble::factory()->create();
    $ownEnsemble->addMember($user, SecLevel::Admin);
    $ensemble = Ensemble::factory()->create();
    invitation(['ensemble_id' => $ensemble->id, 'email' => $user->email, 'seclevel' => SecLevel::Guest]);

    $this->actingAs($user)->get(route('invitations.accept', 'plain-token'))->assertOk();

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->call('join')
        ->assertRedirect(route('dashboard'));

    expect($ensemble->secLevelOf($user))->toBe(SecLevel::Guest)
        ->and($ownEnsemble->secLevelOf($user))->toBe(SecLevel::Admin)
        ->and(User::count())->toBe(1)
        ->and(Invitation::count())->toBe(0);
});

test('an existing user cannot take over the account by setting a password', function () {
    $user = User::factory()->create();
    invitation(['email' => $user->email]);

    $this->actingAs($user);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('register')
        ->assertForbidden();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeFalse();
});

test('someone logged in as a different account cannot accept', function () {
    $invited = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    invitation(['ensemble_id' => $ensemble->id, 'email' => $invited->email]);
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('Log out, then open the link again');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->call('join')
        ->assertForbidden();

    expect($ensemble->secLevelOf($other))->toBeNull()
        ->and($ensemble->secLevelOf($invited))->toBeNull();
});

test('an expired invitation cannot be accepted', function () {
    $ensemble = Ensemble::factory()->create();
    Invitation::factory()->withToken('plain-token')->expired()->create([
        'ensemble_id' => $ensemble->id,
        'email' => 'jane@example.com',
    ]);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('This invitation has expired');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertStatus(410);

    expect(User::where('email', 'jane@example.com')->exists())->toBeFalse();
});

test('an invitation link only works once', function () {
    invitation(['email' => 'jane@example.com']);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register');

    auth()->logout();

    $this->get(route('invitations.accept', 'plain-token'))->assertNotFound();
});
