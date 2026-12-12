<?php

use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * An ensemble with its All Members group and an admin who sent the invitation.
 */
function invitingEnsemble(): Ensemble
{
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);
    $admin = User::factory()->create(['first_name' => 'Pat', 'last_name' => 'Smith']);
    $ensemble->users()->attach($admin, ['role' => Role::Admin]);
    Group::createAllMembersFor($ensemble);

    return $ensemble;
}

function openInvitation(Ensemble $ensemble, array $attributes = [], string $token = 'plain-token'): Invitation
{
    return Invitation::factory()->withToken($token)->create([
        'ensemble_id' => $ensemble->id,
        'invited_by' => $ensemble->users()->first()?->id,
        'first_name' => 'Jamie',
        'last_name' => 'Nguyen',
        'email' => 'jamie@example.com',
        ...$attributes,
    ]);
}

function invitedMembership(User $user, Ensemble $ensemble): ?Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->first();
}

test('the link lives at the root, outside /app', function () {
    expect(route('invitations.accept', 'abc', false))->toBe('/invitations/abc');
});

test('an unknown link is not found', function () {
    $this->get(route('invitations.accept', 'nonsense'))->assertNotFound();
});

test('a brand new person sees who invited them, with their name filled in', function () {
    $ensemble = invitingEnsemble();
    openInvitation($ensemble);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('Join Bendigo Big Band')
        ->assertSee('Pat Smith has invited you to join as a member.')
        ->assertSee('jamie@example.com')
        ->assertDontSee('Ensemble name');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->assertSet('first_name', 'Jamie')
        ->assertSet('last_name', 'Nguyen');
});

test('a brand new person chooses a password and lands in the ensemble, not a new one', function () {
    $ensemble = invitingEnsemble();
    $saxes = Group::factory()->for($ensemble)->create(['name' => 'Saxophones']);
    $invitation = openInvitation($ensemble, ['role' => Role::Moderator]);
    $invitation->groups()->attach($saxes);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $user = User::where('email', 'jamie@example.com')->sole();
    $membership = invitedMembership($user, $ensemble);

    expect($user->name)->toBe('Jamie Nguyen')
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($membership->role)->toBe(Role::Moderator)
        ->and($membership->groups->pluck('name')->sort()->values()->all())->toBe(['All Members', 'Saxophones'])
        ->and($user->ensembles()->count())->toBe(1)
        ->and($user->currentEnsemble()->is($ensemble))->toBeTrue()
        ->and(Ensemble::count())->toBe(1)
        ->and(Invitation::sole()->status)->toBe(InvitationStatus::Accepted);

    $this->assertAuthenticatedAs($user);
});

test('a brand new person can fix the spelling of their name', function () {
    openInvitation(invitingEnsemble());

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('first_name', 'Jamie-Lee')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasNoErrors();

    expect(User::where('email', 'jamie@example.com')->sole()->name)->toBe('Jamie-Lee Nguyen');
});

test('a brand new person must type their password twice', function () {
    openInvitation(invitingEnsemble());

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'different')
        ->call('register')
        ->assertHasErrors(['password']);

    expect(User::where('email', 'jamie@example.com')->exists())->toBeFalse();
});

test('a guest joins without going into All Members', function () {
    $ensemble = invitingEnsemble();
    openInvitation($ensemble, ['role' => Role::Guest]);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register');

    $membership = invitedMembership(User::where('email', 'jamie@example.com')->sole(), $ensemble);

    expect($membership->role)->toBe(Role::Guest)
        ->and($membership->groups)->toHaveCount(0);
});

test('a group deleted after the invitation went out is simply skipped', function () {
    $ensemble = invitingEnsemble();
    $saxes = Group::factory()->for($ensemble)->create();
    openInvitation($ensemble)->groups()->attach($saxes);
    $saxes->delete();

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasNoErrors();

    $membership = invitedMembership(User::where('email', 'jamie@example.com')->sole(), $ensemble);

    expect($membership->groups->pluck('name')->all())->toBe(['All Members']);
});

test('someone with an account who is logged out is sent to log in first', function () {
    $user = User::factory()->create(['email' => 'jamie@example.com']);
    openInvitation(invitingEnsemble(), ['email' => 'JAMIE@example.com']);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(route('invitations.accept', 'plain-token'));
});

test('someone with an account presses Join and that ensemble becomes the one they look at', function () {
    $user = User::factory()->create(['email' => 'jamie@example.com']);
    $own = Ensemble::factory()->create();
    $own->users()->attach($user, ['role' => Role::Admin]);
    $user->switchEnsemble($own);

    $ensemble = invitingEnsemble();
    $choir = Group::factory()->for($ensemble)->create(['name' => 'Choir']);
    openInvitation($ensemble, ['role' => Role::Member])->groups()->attach($choir);

    $this->actingAs($user)->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('data-test="join-button"', false)
        ->assertDontSee('Type it again');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->call('joinEnsemble')
        ->assertRedirect(route('dashboard'));

    $membership = invitedMembership($user, $ensemble);

    expect($membership->role)->toBe(Role::Member)
        ->and($membership->groups->pluck('name')->sort()->values()->all())->toBe(['All Members', 'Choir'])
        ->and(invitedMembership($user, $own)->role)->toBe(Role::Admin)
        ->and($user->fresh()->currentEnsemble()->is($ensemble))->toBeTrue()
        ->and(User::where('email', 'jamie@example.com')->count())->toBe(1)
        ->and(Invitation::sole()->status)->toBe(InvitationStatus::Accepted);
});

test('someone with an account cannot take it over by setting a password', function () {
    $user = User::factory()->create(['email' => 'jamie@example.com']);
    openInvitation(invitingEnsemble());

    $this->actingAs($user);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('register')
        ->assertForbidden();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeFalse();
});

test('someone logged in as a different account cannot accept', function () {
    User::factory()->create(['email' => 'jamie@example.com']);
    $ensemble = invitingEnsemble();
    openInvitation($ensemble);
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('Log out, then open the link again');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->call('joinEnsemble')
        ->assertForbidden();

    expect(invitedMembership($other, $ensemble))->toBeNull();
});

test('someone already in the ensemble just goes home, with their place unchanged', function () {
    $ensemble = invitingEnsemble();
    $user = User::factory()->create(['email' => 'jamie@example.com']);
    $ensemble->users()->attach($user, ['role' => Role::Moderator]);
    openInvitation($ensemble, ['role' => Role::Guest]);

    $this->actingAs($user);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->call('joinEnsemble')
        ->assertRedirect(route('dashboard'));

    expect(invitedMembership($user, $ensemble)->role)->toBe(Role::Moderator)
        ->and(Invitation::sole()->status)->toBe(InvitationStatus::Accepted);
});

test('an expired link cannot be used', function () {
    $ensemble = invitingEnsemble();
    Invitation::factory()->withToken('plain-token')->expired()->create([
        'ensemble_id' => $ensemble->id,
        'email' => 'jamie@example.com',
    ]);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('This link has run out');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertStatus(410);

    expect(User::where('email', 'jamie@example.com')->exists())->toBeFalse();
});

test('a link only works once, and the invitation is kept as accepted', function () {
    openInvitation(invitingEnsemble());

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register');

    auth()->logout();

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('This invitation has already been used.');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertStatus(410);

    expect(User::where('email', 'jamie@example.com')->count())->toBe(1);
});

test('a cancelled invitation cannot be used', function () {
    openInvitation(invitingEnsemble(), ['status' => InvitationStatus::Cancelled]);

    $this->get(route('invitations.accept', 'plain-token'))
        ->assertOk()
        ->assertSee('This invitation was cancelled.');

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertStatus(410);

    expect(User::where('email', 'jamie@example.com')->exists())->toBeFalse();
});

test('an invitation that has run out counts as timed out', function () {
    $invitation = openInvitation(invitingEnsemble(), ['expires_at' => now()->subMinute()]);

    expect($invitation->status)->toBe(InvitationStatus::Pending)
        ->and($invitation->currentStatus())->toBe(InvitationStatus::TimedOut)
        ->and($invitation->isOpen())->toBeFalse();
});

test('joining is written to the activity log', function () {
    $ensemble = invitingEnsemble();
    $invitation = openInvitation($ensemble, ['role' => Role::Member]);

    Livewire::test('pages::invitations.accept', ['token' => 'plain-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register');

    $user = User::where('email', 'jamie@example.com')->sole();
    $joined = Activity::where('log_name', 'invitations')->where('event', 'accepted')->sole();

    expect($joined->causer->is($user))->toBeTrue()
        ->and($joined->subject->is(invitedMembership($user, $ensemble)))->toBeTrue()
        ->and($joined->properties['invitation_id'])->toBe($invitation->id)
        ->and($joined->properties['role'])->toBe('member')
        ->and(Activity::where('log_name', 'registration')->where('causer_id', $user->id)->exists())->toBeTrue();
});
