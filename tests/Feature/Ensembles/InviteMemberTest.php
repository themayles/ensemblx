<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitedToEnsemble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function inviter(Ensemble $ensemble, Role $role): User
{
    $user = User::factory()->create();
    $ensemble->addMember($user, $role);

    return $user;
}

function inviteForm(Ensemble $ensemble, string $email = 'new@example.com', Role $role = Role::Member)
{
    return Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])
        ->set('name', 'New Person')
        ->set('email', $email)
        ->set('role', $role->value);
}

test('an admin can invite someone with any role', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Admin));

    inviteForm($ensemble, role: $role)
        ->call('invite')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensembles.admin.members', $ensemble));

    $invitation = $ensemble->invitations()->sole();

    expect($invitation->name)->toBe('New Person')
        ->and($invitation->email)->toBe('new@example.com')
        ->and($invitation->role)->toBe($role)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();
})->with(Role::cases());

test('a moderator can invite at moderator, member and guest level', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Moderator));

    inviteForm($ensemble, role: $role)->call('invite')->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->role)->toBe($role);
})->with([Role::Moderator, Role::Member, Role::Guest]);

test('a moderator cannot invite an admin', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Moderator));

    inviteForm($ensemble, role: Role::Admin)
        ->call('invite')
        ->assertHasErrors(['role']);

    expect($ensemble->invitations()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('moderators are not offered admin in the dropdown', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(inviter($ensemble, Role::Moderator));
    expect(Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])->get('roles'))
        ->toBe([Role::Moderator, Role::Member, Role::Guest]);

    $this->actingAs(inviter($ensemble, Role::Admin));
    expect(Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])->get('roles'))
        ->toBe(Role::cases());
});

test('members and guests cannot send invitations', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, $role));

    inviteForm($ensemble)->call('invite')->assertForbidden();

    expect($ensemble->invitations()->count())->toBe(0);
})->with([Role::Member, Role::Guest]);

test('the super admin can invite an admin', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(User::factory()->create(['is_super_admin' => true]));

    inviteForm($ensemble, role: Role::Admin)->call('invite')->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->role)->toBe(Role::Admin);
});

test('the invitation is emailed with a link that accepts it', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Riverside Brass Band']);
    $this->actingAs(inviter($ensemble, Role::Admin));

    inviteForm($ensemble)->call('invite');

    $invitation = $ensemble->invitations()->sole();

    Notification::assertSentTo(
        new AnonymousNotifiable,
        InvitedToEnsemble::class,
        function (InvitedToEnsemble $notification, array $channels, AnonymousNotifiable $notifiable) use ($invitation) {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'new@example.com'
                && Invitation::findByToken($notification->token)?->is($invitation)
                && $mail->actionUrl === route('invitations.accept', $notification->token)
                && str_contains($mail->subject, 'Riverside Brass Band');
        },
    );
});

test('name, email and role are required', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Admin));

    Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])
        ->call('invite')
        ->assertHasErrors(['name' => 'required', 'email' => 'required', 'role' => 'required']);
});

test('someone already in the ensemble cannot be invited', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Admin));
    $member = inviter($ensemble, Role::Member);

    inviteForm($ensemble, email: $member->email)
        ->call('invite')
        ->assertHasErrors(['email']);

    expect($ensemble->invitations()->count())->toBe(0);
});

test('inviting the same email again replaces the earlier invitation', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, Role::Admin));

    inviteForm($ensemble, role: Role::Guest)->call('invite');
    inviteForm($ensemble, role: Role::Member)->call('invite');

    expect($ensemble->invitations()->sole()->role)->toBe(Role::Member);
});
