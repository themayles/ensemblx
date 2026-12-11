<?php

use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitedToEnsemble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function historyPerson(Ensemble $ensemble, Role $role = Role::Admin): User
{
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function historyInvitation(Ensemble $ensemble, array $attributes = []): Invitation
{
    return Invitation::factory()->create(['ensemble_id' => $ensemble->id, ...$attributes]);
}

test('admins and moderators see the Invitations section on the Members page', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(historyPerson($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertSee('data-test="invitations"', false)
        ->assertSee('No invitations yet.');
})->with([Role::Admin, Role::Moderator]);

test('members and guests do not see invitations', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    historyInvitation($ensemble, ['first_name' => 'Secret', 'last_name' => 'Person']);

    $this->actingAs(historyPerson($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertDontSee('data-test="invitations"', false)
        ->assertDontSee('Secret Person');
})->with([Role::Member, Role::Guest]);

test('the history shows every invitation with its status, most recently sent first', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    historyInvitation($ensemble, ['first_name' => 'Ada', 'last_name' => 'Old', 'status' => InvitationStatus::Accepted, 'expires_at' => now()->subDays(20)]);
    historyInvitation($ensemble, ['first_name' => 'Bo', 'last_name' => 'Timed', 'expires_at' => now()->subDay()]);
    historyInvitation($ensemble, ['first_name' => 'Cy', 'last_name' => 'Cancelled', 'status' => InvitationStatus::Cancelled, 'expires_at' => now()->addDays(2)]);
    historyInvitation($ensemble, ['first_name' => 'Ed', 'last_name' => 'Waiting', 'email' => 'ed@example.com', 'expires_at' => now()->addDays(7)]);
    historyInvitation($other, ['first_name' => 'Not', 'last_name' => 'Ours']);

    $this->actingAs(historyPerson($ensemble))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder([
            'Ed Waiting', 'ed@example.com', 'Pending',
            'Cy Cancelled', 'Cancelled',
            'Bo Timed', 'Timed out',
            'Ada Old', 'Accepted',
        ])
        ->assertSee('Sent '.now()->timezone('Australia/Melbourne')->format('D j M Y'))
        ->assertDontSee('Not Ours');
});

test('pending, cancelled and timed out invitations can be resent; accepted ones cannot', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = historyPerson($ensemble);

    foreach ([
        [InvitationStatus::Pending, now()->addDay(), true],
        [InvitationStatus::Cancelled, now()->addDay(), true],
        [InvitationStatus::Pending, now()->subDay(), true],
        [InvitationStatus::Accepted, now()->addDay(), false],
    ] as [$status, $expires, $allowed]) {
        $invitation = historyInvitation($ensemble, ['status' => $status, 'expires_at' => $expires]);

        expect($admin->can('resend', $invitation))->toBe($allowed);
    }
});

test('only pending invitations can be cancelled', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = historyPerson($ensemble);

    expect($admin->can('cancel', historyInvitation($ensemble)))->toBeTrue()
        ->and($admin->can('cancel', historyInvitation($ensemble, ['status' => InvitationStatus::Cancelled])))->toBeFalse()
        ->and($admin->can('cancel', historyInvitation($ensemble, ['status' => InvitationStatus::Accepted])))->toBeFalse()
        ->and($admin->can('cancel', historyInvitation($ensemble, ['expires_at' => now()->subDay()])))->toBeFalse();
});

test('cancelling stops the link working, keeps the invitation and logs it', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = historyPerson($ensemble);
    $invitation = Invitation::factory()->withToken('cancel-me')->create(['ensemble_id' => $ensemble->id]);
    $this->actingAs($admin);

    Livewire::test('pages::ensemble.members')
        ->assertSee('data-test="cancel-invitation"', false)
        ->call('cancelInvitation', $invitation->id)
        ->assertSee('Cancelled');

    expect($invitation->fresh()->status)->toBe(InvitationStatus::Cancelled);

    $entry = Activity::where('log_name', 'invitations')->where('event', 'cancelled')->sole();
    expect($entry->causer->is($admin))->toBeTrue()
        ->and($entry->subject->is($invitation))->toBeTrue();

    auth()->logout();
    $this->get(route('invitations.accept', 'cancel-me'))->assertSee('This invitation was cancelled.');
});

test('moderators cannot resend or cancel an admin invitation', function () {
    $ensemble = Ensemble::factory()->create();
    $moderator = historyPerson($ensemble, Role::Moderator);
    $forAdmin = historyInvitation($ensemble, ['role' => Role::Admin]);
    $forMember = historyInvitation($ensemble, ['role' => Role::Member]);
    $this->actingAs($moderator);

    expect($moderator->can('resend', $forAdmin))->toBeFalse()
        ->and($moderator->can('cancel', $forAdmin))->toBeFalse()
        ->and($moderator->can('cancel', $forMember))->toBeTrue();

    Livewire::test('pages::ensemble.members')
        ->call('cancelInvitation', $forAdmin->id)
        ->assertForbidden();

    $this->get(route('ensemble.members.invite', ['resend' => $forAdmin->id]))->assertNotFound();
});

test('Resend opens the form filled in from the invitation', function () {
    $ensemble = Ensemble::factory()->create();
    $saxes = Group::factory()->for($ensemble)->create();
    $invitation = historyInvitation($ensemble, [
        'first_name' => 'Jamie',
        'last_name' => 'Nguyen',
        'email' => 'jamie@example.com',
        'role' => Role::Guest,
        'expires_at' => now()->subDays(2),
    ]);
    $invitation->groups()->attach($saxes);
    $this->actingAs(historyPerson($ensemble));

    $this->get(route('ensemble.members'))
        ->assertSee(route('ensemble.members.invite', ['resend' => $invitation->id]));

    $this->get(route('ensemble.members.invite', ['resend' => $invitation->id]))
        ->assertOk()
        ->assertSee('Send the invitation again');

    Livewire::withQueryParams(['resend' => $invitation->id])
        ->test('pages::ensemble.invite')
        ->assertSet('first_name', 'Jamie')
        ->assertSet('last_name', 'Nguyen')
        ->assertSet('email', 'jamie@example.com')
        ->assertSet('role', 'guest')
        ->assertSet('groups', [(string) $saxes->id]);
});

test('sending again updates that invitation with any changes and a fresh link', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = historyPerson($ensemble);
    $invitation = historyInvitation($ensemble, [
        'first_name' => 'Jamie',
        'last_name' => 'Nguyen',
        'email' => 'jamie@example.com',
        'status' => InvitationStatus::Cancelled,
        'expires_at' => now()->subDays(3),
    ]);
    $oldToken = $invitation->token;
    $this->actingAs($admin);

    Livewire::withQueryParams(['resend' => $invitation->id])
        ->test('pages::ensemble.invite')
        ->set('email', 'jamie.n@example.com')
        ->set('role', 'moderator')
        ->call('send')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensemble.members'));

    $invitation->refresh();

    expect(Invitation::count())->toBe(1)
        ->and($invitation->status)->toBe(InvitationStatus::Pending)
        ->and($invitation->email)->toBe('jamie.n@example.com')
        ->and($invitation->role)->toBe(Role::Moderator)
        ->and($invitation->token)->not->toBe($oldToken)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue()
        ->and(Activity::where('log_name', 'invitations')->where('event', 'resent')->where('subject_id', $invitation->id)->exists())->toBeTrue();

    Notification::assertSentTo(new AnonymousNotifiable, InvitedToEnsemble::class,
        fn (InvitedToEnsemble $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'jamie.n@example.com');
});

test('resending one invitation cancels any other pending invitation to the same email', function () {
    $ensemble = Ensemble::factory()->create();
    $cancelled = historyInvitation($ensemble, ['email' => 'jamie@example.com', 'status' => InvitationStatus::Cancelled]);
    $pending = historyInvitation($ensemble, ['email' => 'jamie@example.com']);
    $this->actingAs(historyPerson($ensemble));

    Livewire::withQueryParams(['resend' => $cancelled->id])
        ->test('pages::ensemble.invite')
        ->call('send')
        ->assertHasNoErrors();

    expect($cancelled->fresh()->status)->toBe(InvitationStatus::Pending)
        ->and($pending->fresh()->status)->toBe(InvitationStatus::Cancelled);
});

test('accepted invitations and other ensembles\' invitations cannot be resent', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(historyPerson($ensemble));

    $accepted = historyInvitation($ensemble, ['status' => InvitationStatus::Accepted]);
    $elsewhere = historyInvitation(Ensemble::factory()->create());

    $this->get(route('ensemble.members.invite', ['resend' => $accepted->id]))->assertNotFound();
    $this->get(route('ensemble.members.invite', ['resend' => $elsewhere->id]))->assertNotFound();
});

test('a timed out invitation can be sent again with a fresh link', function () {
    $ensemble = Ensemble::factory()->create();
    $invitation = historyInvitation($ensemble, ['expires_at' => now()->subDays(3)]);
    $this->actingAs(historyPerson($ensemble));

    $this->get(route('ensemble.members'))
        ->assertSee('Timed out')
        ->assertSee(route('ensemble.members.invite', ['resend' => $invitation->id]));

    Livewire::withQueryParams(['resend' => $invitation->id])
        ->test('pages::ensemble.invite')
        ->call('send')
        ->assertHasNoErrors();

    $invitation->refresh();

    expect(Invitation::count())->toBe(1)
        ->and($invitation->currentStatus())->toBe(InvitationStatus::Pending)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();
});

test('the invitations sit in their own box after the members box', function () {
    $ensemble = Ensemble::factory()->create();
    historyInvitation($ensemble, ['first_name' => 'Ed', 'last_name' => 'Waiting']);

    $this->actingAs(historyPerson($ensemble))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['data-test="members-list"', '</ul>', 'data-test="invitations"', 'Ed Waiting'], false);
});
