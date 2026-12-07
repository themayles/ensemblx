<?php

use App\Enums\SecLevel;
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

function inviter(Ensemble $ensemble, SecLevel $seclevel): User
{
    $user = User::factory()->create();
    $ensemble->addMember($user, $seclevel);

    return $user;
}

function inviteForm(Ensemble $ensemble, string $email = 'new@example.com', SecLevel $seclevel = SecLevel::Member)
{
    return Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])
        ->set('name', 'New Person')
        ->set('email', $email)
        ->set('seclevel', (string) $seclevel->value);
}

test('an admin can invite someone at any security level', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Admin));

    inviteForm($ensemble, seclevel: $seclevel)
        ->call('invite')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensembles.admin.members', $ensemble));

    $invitation = $ensemble->invitations()->sole();

    expect($invitation->name)->toBe('New Person')
        ->and($invitation->email)->toBe('new@example.com')
        ->and($invitation->seclevel)->toBe($seclevel)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();
})->with(SecLevel::cases());

test('a moderator can invite at moderator, member and guest level', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Moderator));

    inviteForm($ensemble, seclevel: $seclevel)->call('invite')->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->seclevel)->toBe($seclevel);
})->with([SecLevel::Moderator, SecLevel::Member, SecLevel::Guest]);

test('a moderator cannot invite an admin', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Moderator));

    inviteForm($ensemble, seclevel: SecLevel::Admin)
        ->call('invite')
        ->assertHasErrors(['seclevel']);

    expect($ensemble->invitations()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('moderators are not offered admin in the dropdown', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(inviter($ensemble, SecLevel::Moderator));
    expect(Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])->get('seclevels'))
        ->toBe([SecLevel::Moderator, SecLevel::Member, SecLevel::Guest]);

    $this->actingAs(inviter($ensemble, SecLevel::Admin));
    expect(Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])->get('seclevels'))
        ->toBe(SecLevel::cases());
});

test('members and guests cannot send invitations', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, $seclevel));

    inviteForm($ensemble)->call('invite')->assertForbidden();

    expect($ensemble->invitations()->count())->toBe(0);
})->with([SecLevel::Member, SecLevel::Guest]);

test('the super admin can invite an admin', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(User::factory()->create(['is_super_admin' => true]));

    inviteForm($ensemble, seclevel: SecLevel::Admin)->call('invite')->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->seclevel)->toBe(SecLevel::Admin);
});

test('the invitation is emailed with a link that accepts it', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Riverside Brass Band']);
    $this->actingAs(inviter($ensemble, SecLevel::Admin));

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

test('name, email and security level are required', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Admin));

    Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])
        ->call('invite')
        ->assertHasErrors(['name' => 'required', 'email' => 'required', 'seclevel' => 'required']);
});

test('someone already in the ensemble cannot be invited', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Admin));
    $member = inviter($ensemble, SecLevel::Member);

    inviteForm($ensemble, email: $member->email)
        ->call('invite')
        ->assertHasErrors(['email']);

    expect($ensemble->invitations()->count())->toBe(0);
});

test('inviting the same email again replaces the earlier invitation', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(inviter($ensemble, SecLevel::Admin));

    inviteForm($ensemble, seclevel: SecLevel::Guest)->call('invite');
    inviteForm($ensemble, seclevel: SecLevel::Member)->call('invite');

    expect($ensemble->invitations()->sole()->seclevel)->toBe(SecLevel::Member);
});
