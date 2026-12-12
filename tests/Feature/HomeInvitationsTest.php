<?php

use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Someone with an account who is already in one ensemble, and another ensemble that invited them.
 *
 * @return array{0: User, 1: Ensemble, 2: Ensemble}
 */
function homeInvitee(): array
{
    $user = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Nguyen', 'email' => 'jamie@example.com']);
    $own = Ensemble::factory()->create(['name' => 'Ballarat Brass']);
    $own->users()->attach($user, ['role' => Role::Member]);

    $inviting = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);
    $admin = User::factory()->create(['first_name' => 'Pat', 'last_name' => 'Smith']);
    $inviting->users()->attach($admin, ['role' => Role::Admin]);
    Group::createAllMembersFor($inviting);

    return [$user, $own, $inviting];
}

function homeInvitation(Ensemble $ensemble, array $attributes = []): Invitation
{
    return Invitation::factory()->create([
        'ensemble_id' => $ensemble->id,
        'invited_by' => $ensemble->users()->first()?->id,
        'first_name' => 'Jamie',
        'last_name' => 'Nguyen',
        'email' => 'jamie@example.com',
        ...$attributes,
    ]);
}

test('an invitation waiting for you shows on Home with a Join button', function () {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="home-invitation"', false)
        ->assertSee('You&#039;ve been invited to join Bendigo Big Band', false)
        ->assertSee('Pat Smith has invited you to join as a member.')
        ->assertSee('data-test="home-invitation-join"', false);
});

test('the email address matches whatever its capitals', function () {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting, ['email' => 'Jamie@Example.com']);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')->assertSee('Bendigo Big Band');
});

test('pressing Join puts you in the ensemble, makes it current and marks the invitation accepted', function () {
    [$user, , $inviting] = homeInvitee();
    $saxes = Group::factory()->for($inviting)->create(['name' => 'Saxophones']);
    $invitation = homeInvitation($inviting, ['role' => Role::Moderator]);
    $invitation->groups()->attach($saxes);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')
        ->call('joinEnsemble', $invitation->id)
        ->assertRedirect(route('dashboard'));

    $membership = Membership::where('user_id', $user->id)->where('ensemble_id', $inviting->id)->sole();

    expect($membership->role)->toBe(Role::Moderator)
        ->and($membership->groups->pluck('name')->sort()->values()->all())->toBe(['All Members', 'Saxophones'])
        ->and($user->fresh()->currentEnsemble()->is($inviting))->toBeTrue()
        ->and($invitation->fresh()->status)->toBe(InvitationStatus::Accepted)
        ->and(Activity::where('log_name', 'invitations')->where('event', 'accepted')->count())->toBe(1);

    Livewire::test('pages::home.invitations')->assertDontSee('Bendigo Big Band');
});

test('nothing shows when there is no invitation for you', function () {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting, ['email' => 'someone.else@example.com']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="home-invitation"', false);
});

test('a timed out invitation does not show', function () {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting, ['expires_at' => now()->subMinute()]);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')->assertDontSee('Bendigo Big Band');
});

test('cancelled and accepted invitations do not show', function (InvitationStatus $status) {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting, ['status' => $status]);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')->assertDontSee('Bendigo Big Band');
})->with([InvitationStatus::Cancelled, InvitationStatus::Accepted]);

test('an invitation to an ensemble you are already in does not show', function () {
    [$user, $own] = homeInvitee();
    homeInvitation($own);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')->assertDontSee('Ballarat Brass');
});

test('you cannot join with someone else\'s invitation', function () {
    [$user, , $inviting] = homeInvitee();
    $invitation = homeInvitation($inviting, ['email' => 'someone.else@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')
        ->call('joinEnsemble', $invitation->id)
        ->assertNotFound();

    expect($user->membershipOf($inviting))->toBeNull()
        ->and($invitation->fresh()->status)->toBe(InvitationStatus::Pending);
});

test('you cannot join with a timed out invitation', function () {
    [$user, , $inviting] = homeInvitee();
    $invitation = homeInvitation($inviting, ['expires_at' => now()->subMinute()]);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')
        ->call('joinEnsemble', $invitation->id)
        ->assertNotFound();

    expect($user->membershipOf($inviting))->toBeNull();
});

test('the role reads naturally with a or an in front', function (Role $role, string $words) {
    [$user, , $inviting] = homeInvitee();
    homeInvitation($inviting, ['role' => $role]);

    $this->actingAs($user);

    Livewire::test('pages::home.invitations')->assertSee("Pat Smith has invited you to join as {$words}.");
})->with([
    [Role::Admin, 'an admin'],
    [Role::Moderator, 'a moderator'],
    [Role::Member, 'a member'],
    [Role::Guest, 'a guest'],
]);
