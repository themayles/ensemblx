<?php

use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitedToEnsemble;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/**
 * An ensemble with its All Members group, and a person in it with a role.
 */
function inviterIn(Ensemble $ensemble, Role $role = Role::Admin): User
{
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function ensembleToInviteTo(): Ensemble
{
    $ensemble = Ensemble::factory()->create();
    Group::createAllMembersFor($ensemble);

    return $ensemble;
}

function fillInvite(string $email = 'jamie@example.com', string $role = 'member', array $groups = [])
{
    return Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Jamie')
        ->set('last_name', 'Nguyen')
        ->set('email', $email)
        ->set('role', $role)
        ->set('groups', $groups);
}

test('the invite page lives under /app in the Ensemble section', function () {
    expect(route('ensemble.members.invite', absolute: false))->toBe('/app/ensemble/members/invite');
});

test('admins and moderators see the invite button and page', function (Role $role) {
    $ensemble = ensembleToInviteTo();

    $this->actingAs(inviterIn($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertSee('data-test="invite-button"', false);

    $this->get(route('ensemble.members.invite'))->assertOk()->assertSee('Invite a member');
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot invite', function (Role $role) {
    $ensemble = ensembleToInviteTo();

    $this->actingAs(inviterIn($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertDontSee('data-test="invite-button"', false);

    $this->get(route('ensemble.members.invite'))->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensemble.members.invite'))->assertRedirect(route('login'));
});

test('an admin invites someone, who gets an email with a link', function () {
    $ensemble = ensembleToInviteTo();
    $admin = inviterIn($ensemble);
    $this->actingAs($admin);

    fillInvite('Jamie@Example.com')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('first_name', '')
        ->assertSet('email', '');

    $invitation = Invitation::sole();

    expect($invitation->ensemble_id)->toBe($ensemble->id)
        ->and($invitation->name)->toBe('Jamie Nguyen')
        ->and($invitation->email)->toBe('jamie@example.com')
        ->and($invitation->role)->toBe(Role::Member)
        ->and($invitation->invited_by)->toBe($admin->id)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();

    Notification::assertSentTo(
        new AnonymousNotifiable,
        InvitedToEnsemble::class,
        function (InvitedToEnsemble $notification, array $channels, AnonymousNotifiable $notifiable) use ($invitation, $ensemble, $admin) {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'jamie@example.com'
                && $notification->invitation->is($invitation)
                && Invitation::findByToken(basename($notification->url()))?->is($invitation)
                && str_contains($mail->subject, $ensemble->name)
                && in_array($admin->name.' has invited you to join '.$ensemble->name.' on ensemblx.', $mail->introLines, true);
        }
    );
});

test('the invitation email is sent from the queue', function () {
    expect(new InvitedToEnsemble(Invitation::factory()->create(), 'token'))
        ->toBeInstanceOf(ShouldQueue::class);
});

test('the inviter picks the groups the person will join', function () {
    $ensemble = ensembleToInviteTo();
    $saxes = Group::factory()->for($ensemble)->create(['name' => 'Saxophones']);
    $committee = Group::factory()->for($ensemble)->private()->create(['name' => 'Committee']);
    $elsewhere = Group::factory()->create(['name' => 'Trumpets']);
    $this->actingAs(inviterIn($ensemble, Role::Moderator));

    $this->get(route('ensemble.members.invite'))
        ->assertSeeInOrder(['Committee', 'Saxophones'])
        ->assertDontSee('Trumpets');

    fillInvite(groups: [(string) $saxes->id, (string) $elsewhere->id])->call('send')->assertHasNoErrors();

    expect(Invitation::sole()->groups->pluck('id')->all())->toBe([$saxes->id]);
});

test('All Members is not offered, because it fills itself', function () {
    $ensemble = ensembleToInviteTo();
    Group::factory()->for($ensemble)->create(['name' => 'Saxophones']);
    $this->actingAs(inviterIn($ensemble));

    $allMembers = $ensemble->groups()->where('is_all_members', true)->sole();

    expect(Livewire::test('pages::ensemble.invite')->instance()->groupOptions()->pluck('name')->all())
        ->toBe(['Saxophones']);

    fillInvite(groups: [(string) $allMembers->id])->call('send');

    expect(Invitation::sole()->groups)->toHaveCount(0);
});

test('only admins can invite someone as an admin', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble, Role::Moderator));

    fillInvite(role: 'admin')->call('send')->assertHasErrors(['role']);
    expect(Invitation::count())->toBe(0);

    fillInvite(role: 'moderator')->call('send')->assertHasNoErrors();
    expect(Invitation::sole()->role)->toBe(Role::Moderator);
});

test('an admin can invite another admin', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));

    fillInvite(role: 'admin')->call('send')->assertHasNoErrors();

    expect(Invitation::sole()->role)->toBe(Role::Admin);
});

test('a moderator is not offered the admin role', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble, Role::Moderator));

    expect(Livewire::test('pages::ensemble.invite')->instance()->roles())
        ->toBe([Role::Moderator, Role::Member, Role::Guest]);
});

test('names, a real email and a role are needed', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('email', 'not an email')
        ->set('role', 'boss')
        ->call('send')
        ->assertHasErrors(['first_name', 'last_name', 'email', 'role']);

    Notification::assertNothingSent();
});

test('someone already in the ensemble cannot be invited', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));
    inviterIn($ensemble, Role::Member)->update(['email' => 'jamie@example.com']);

    fillInvite('JAMIE@example.com')->call('send')->assertHasErrors(['email']);

    expect(Invitation::count())->toBe(0);
});

test('someone with an account in another ensemble can be invited', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));
    inviterIn(Ensemble::factory()->create())->update(['email' => 'jamie@example.com']);

    fillInvite()->call('send')->assertHasNoErrors();

    expect(Invitation::count())->toBe(1);
});

test('inviting the same email again updates the pending invitation with a fresh link', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));

    fillInvite()->call('send');
    $first = Invitation::sole();
    $this->travel(2)->days();

    fillInvite(role: 'guest')->call('send');

    $invitation = Invitation::sole();
    $links = [];
    Notification::assertSentTimes(InvitedToEnsemble::class, 2);
    Notification::assertSentTo(new AnonymousNotifiable, InvitedToEnsemble::class, function (InvitedToEnsemble $notification) use (&$links) {
        $links[] = $notification->url();

        return true;
    });

    expect($invitation->id)->toBe($first->id)
        ->and($invitation->role)->toBe(Role::Guest)
        ->and($invitation->token)->not->toBe($first->token)
        ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue()
        ->and(Invitation::findByToken(basename($links[0])))->toBeNull()
        ->and(Invitation::findByToken(basename($links[1]))?->is($invitation))->toBeTrue();
});

test('inviting again after an earlier invitation was used starts a new one', function () {
    $ensemble = ensembleToInviteTo();
    $this->actingAs(inviterIn($ensemble));
    Invitation::factory()->create([
        'ensemble_id' => $ensemble->id,
        'email' => 'jamie@example.com',
        'status' => InvitationStatus::Cancelled,
    ]);

    fillInvite()->call('send');

    expect(Invitation::count())->toBe(2)
        ->and(Invitation::latest('id')->first()->status)->toBe(InvitationStatus::Pending);
});

test('the same email can be invited to two different ensembles', function () {
    $first = ensembleToInviteTo();
    $second = ensembleToInviteTo();
    $admin = inviterIn($first);
    $second->users()->attach($admin, ['role' => Role::Admin]);
    $this->actingAs($admin);

    $admin->switchEnsemble($first);
    fillInvite()->call('send');
    $admin->switchEnsemble($second);
    fillInvite()->call('send');

    expect(Invitation::pluck('ensemble_id')->sort()->values()->all())->toBe([$first->id, $second->id]);
});

test('sending an invitation is written to the activity log', function () {
    $ensemble = ensembleToInviteTo();
    $admin = inviterIn($ensemble);
    $saxes = Group::factory()->for($ensemble)->create();
    $this->actingAs($admin);

    fillInvite(groups: [(string) $saxes->id])->call('send');

    $entry = Activity::where('log_name', 'invitations')->sole();

    expect($entry->event)->toBe('created')
        ->and($entry->description)->toBe('Invited Jamie Nguyen')
        ->and($entry->causer->is($admin))->toBeTrue()
        ->and($entry->subject->is(Invitation::sole()))->toBeTrue()
        ->and($entry->properties['email'])->toBe('jamie@example.com')
        ->and($entry->properties['role'])->toBe('member')
        ->and($entry->properties['group_ids'])->toBe([$saxes->id]);

    fillInvite()->call('send');

    expect(Activity::where('log_name', 'invitations')->latest('id')->first()->event)->toBe('resent');
});
