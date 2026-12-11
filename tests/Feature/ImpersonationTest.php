<?php

use App\Enums\EventAnswer;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function impersonationJoins(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

/**
 * The test session as it is once the super admin has signed in as someone.
 */
function impersonationSession(User $superAdmin, Ensemble $ensemble): array
{
    return [
        Impersonation::SESSION_KEY => $superAdmin->id,
        Impersonation::RETURN_KEY => route('super-admin.ensembles.show', $ensemble),
    ];
}

// The button

test('the super admin sees a Sign in as button for each member, but not for super admins', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = impersonationJoins($ensemble, Role::Admin, ['is_super_admin' => true]);
    $member = impersonationJoins($ensemble);
    impersonationJoins($ensemble, Role::Guest);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertOk()
        ->assertSee(route('super-admin.impersonate', [$ensemble, $member]))
        ->assertDontSee(route('super-admin.impersonate', [$ensemble, $superAdmin]))
        ->assertSee('data-test="impersonate"', false);

    expect(substr_count(
        $this->get(route('super-admin.ensembles.show', $ensemble))->getContent(),
        'data-test="impersonate"',
    ))->toBe(2);
});

// Starting

test('the super admin can sign in as a member, and it is logged', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($superAdmin)
        ->post(route('super-admin.impersonate', [$ensemble, $member]))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas(Impersonation::SESSION_KEY, $superAdmin->id);

    $this->assertAuthenticatedAs($member);

    $entry = Activity::where('log_name', 'impersonation')->sole();

    expect($entry->event)->toBe('started')
        ->and($entry->description)->toBe('Signed in as '.$member->name)
        ->and($entry->causer->is($superAdmin))->toBeTrue()
        ->and($entry->subject->is($member))->toBeTrue();
});

test('a password check the super admin made is not carried over to the member', function () {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('super-admin.impersonate', [$ensemble, $member]))
        ->assertSessionMissing('auth.password_confirmed_at');
});

test('nobody but the super admin can sign in as someone else, not even ensemble admins', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = impersonationJoins($ensemble, Role::Admin);
    $member = impersonationJoins($ensemble);

    $this->actingAs($admin)
        ->post(route('super-admin.impersonate', [$ensemble, $member]))
        ->assertForbidden();

    $this->assertAuthenticatedAs($admin);
    expect(Activity::where('log_name', 'impersonation')->exists())->toBeFalse();
});

test('guests are sent to log in', function () {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble);

    $this->post(route('super-admin.impersonate', [$ensemble, $member]))
        ->assertRedirect(route('login'));
});

test('the super admin cannot sign in as another super admin or as themselves', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = impersonationJoins($ensemble, Role::Admin, ['is_super_admin' => true]);
    $other = impersonationJoins($ensemble, Role::Member, ['is_super_admin' => true]);

    $this->actingAs($superAdmin)
        ->post(route('super-admin.impersonate', [$ensemble, $other]))
        ->assertForbidden();

    $this->post(route('super-admin.impersonate', [$ensemble, $superAdmin]))
        ->assertForbidden();

    $this->assertAuthenticatedAs($superAdmin);
});

test('the person must belong to the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $stranger = impersonationJoins(Ensemble::factory()->create());

    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('super-admin.impersonate', [$ensemble, $stranger]))
        ->assertNotFound();
});

// The banner

test('a banner with Stop shows on every page while signed in as someone else', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $member = impersonationJoins($ensemble, Role::Member, ['first_name' => 'Jamie', 'last_name' => 'Nguyen']);

    $this->actingAs($member)
        ->withSession(impersonationSession($superAdmin, $ensemble))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="impersonation-banner"', false)
        ->assertSee('<strong>Jamie Nguyen</strong>', false)
        ->assertSee(route('impersonate.stop'));
});

test('there is no banner normally', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(impersonationJoins($ensemble))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="impersonation-banner"', false);
});

test('the app opens with the banner even for a member who has not verified their email', function () {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble, Role::Member, ['email_verified_at' => null]);

    $this->actingAs($member)
        ->withSession(impersonationSession(User::factory()->superAdmin()->create(), $ensemble))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="impersonation-banner"', false);
});

test('members who have not verified their email are still asked to, normally', function () {
    $member = impersonationJoins(Ensemble::factory()->create(), Role::Member, ['email_verified_at' => null]);

    $this->actingAs($member)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

// Stopping

test('Stop takes the super admin back to their own account and the ensemble page, and it is logged', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($member)
        ->withSession(impersonationSession($superAdmin, $ensemble))
        ->post(route('impersonate.stop'))
        ->assertRedirect(route('super-admin.ensembles.show', $ensemble))
        ->assertSessionMissing(Impersonation::SESSION_KEY);

    $this->assertAuthenticatedAs($superAdmin);

    $entry = Activity::where('log_name', 'impersonation')->sole();

    expect($entry->event)->toBe('stopped')
        ->and($entry->causer->is($superAdmin))->toBeTrue()
        ->and($entry->subject->is($member))->toBeTrue()
        ->and($entry->getProperty('impersonator'))->toBeNull();
});

test('the whole round trip works', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($superAdmin)->post(route('super-admin.impersonate', [$ensemble, $member]));
    $this->assertAuthenticatedAs($member);

    $this->post(route('impersonate.stop'))->assertRedirect(route('super-admin.ensembles.show', $ensemble));
    $this->assertAuthenticatedAs($superAdmin);

    expect(Activity::where('log_name', 'impersonation')->orderBy('id')->pluck('event')->all())->toBe(['started', 'stopped']);
});

test('Stop does nothing for someone who is not signed in as someone else', function () {
    $member = impersonationJoins(Ensemble::factory()->create());

    $this->actingAs($member)
        ->post(route('impersonate.stop'))
        ->assertForbidden();

    $this->assertAuthenticatedAs($member);
});

// What stays off limits

test('password, two factor and passkey pages are blocked while signed in as someone else', function (string $method, string $route, array $parameters) {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($member)
        ->withSession(impersonationSession(User::factory()->superAdmin()->create(), $ensemble))
        ->{$method}(route($route, $parameters))
        ->assertForbidden();
})->with([
    'security page' => ['get', 'security.edit', []],
    'change password' => ['put', 'user-password.update', []],
    'confirm password' => ['post', 'password.confirm.store', []],
    'turn on two factor' => ['post', 'two-factor.enable', []],
    'turn off two factor' => ['delete', 'two-factor.disable', []],
    'recovery codes' => ['get', 'two-factor.recovery-codes', []],
    'add a passkey' => ['post', 'passkey.store', []],
    'passkey options' => ['get', 'passkey.registration-options', []],
    'remove a passkey' => ['delete', 'passkey.destroy', ['passkey' => 1]],
]);

test('the password and log in tab and the delete account button are hidden while signed in as someone else', function () {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($member)
        ->withSession(impersonationSession(User::factory()->superAdmin()->create(), $ensemble))
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('data-test="security-tab"', false)
        ->assertDontSee('data-test="delete-user-button"', false);
});

test('the tab and delete account button are still there normally', function () {
    $this->actingAs(impersonationJoins(Ensemble::factory()->create()))
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('data-test="security-tab"', false)
        ->assertSee('data-test="delete-user-button"', false);
});

test('the account cannot be deleted while signed in as someone else', function () {
    $ensemble = Ensemble::factory()->create();
    $member = impersonationJoins($ensemble);

    $this->actingAs($member);

    $component = Livewire::test('pages::settings.delete-user-modal');

    $this->withSession([Impersonation::SESSION_KEY => User::factory()->superAdmin()->create()->id]);

    $component->set('password', 'password')
        ->call('deleteUser')
        ->assertForbidden();

    expect($member->fresh())->not->toBeNull();
});

// Doing things as the member

test('the super admin can answer an event for the member, and the log says who really did it', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create(['first_name' => 'Richard', 'last_name' => 'Boss']);
    $member = impersonationJoins($ensemble);
    $membership = Membership::where('user_id', $member->id)->where('ensemble_id', $ensemble->id)->sole();

    $group = Group::factory()->for($ensemble)->create();
    $group->memberships()->attach($membership->id);
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach($group);

    $this->actingAs($member)->withSession([Impersonation::SESSION_KEY => $superAdmin->id]);

    Livewire::test('pages::events.show', ['event' => $event])
        ->call('answer', 'yes')
        ->assertHasNoErrors();

    expect(EventReply::sole()->answer)->toBe(EventAnswer::Yes)
        ->and(EventReply::sole()->membership_id)->toBe($membership->id);

    $entry = Activity::where('log_name', 'events')->where('event', 'answered')->sole();

    expect($entry->causer->is($member))->toBeTrue()
        ->and($entry->getProperty('impersonator_id'))->toBe($superAdmin->id)
        ->and($entry->getProperty('impersonator'))->toBe('Richard Boss')
        ->and($entry->getProperty('answer'))->toBe('yes');
});

test('the activity page shows who really did something while signed in as someone else', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create(['first_name' => 'Richard', 'last_name' => 'Boss']);
    $member = impersonationJoins($ensemble);

    activity('events')->causedBy($member)->withProperties([
        'impersonator_id' => $superAdmin->id,
        'impersonator' => 'Richard Boss',
    ])->log('Said they\'ll be there');

    $this->actingAs($superAdmin)
        ->get(route('super-admin.activity'))
        ->assertOk()
        ->assertSee('data-test="impersonated-by"', false)
        ->assertSee('done by Richard Boss');
});

test('things done normally carry no impersonator', function () {
    $member = impersonationJoins(Ensemble::factory()->create());

    activity('events')->causedBy($member)->log('Said they\'ll be there');

    expect(Activity::where('log_name', 'events')->sole()->getProperty('impersonator_id'))->toBeNull();
});
