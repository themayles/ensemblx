<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function lastDayPerson(Ensemble $ensemble, Role $role = Role::Admin, ?string $until = null, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role, 'access_until' => $until]);

    return $user;
}

function melbourneDay(int $offset = 0): string
{
    return now('Australia/Melbourne')->addDays($offset)->toDateString();
}

test('the last day box only shows for guests', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->assertDontSee('data-test="access-until"', false)
        ->set('role', 'guest')
        ->assertSee('data-test="access-until"', false)
        ->assertSee('Last day (optional)');
});

test('a guest invitation keeps an optional last day', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Dee')
        ->set('last_name', 'Pyle')
        ->set('email', 'dee@example.com')
        ->set('role', 'guest')
        ->set('access_until', melbourneDay(10))
        ->call('send')
        ->assertHasNoErrors();

    expect(Invitation::sole()->access_until->toDateString())->toBe(melbourneDay(10));
});

test('the last day can be left empty', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Dee')
        ->set('last_name', 'Pyle')
        ->set('email', 'dee@example.com')
        ->set('role', 'guest')
        ->call('send')
        ->assertHasNoErrors();

    expect(Invitation::sole()->access_until)->toBeNull();
});

test('only guests keep a last day', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Dee')
        ->set('last_name', 'Pyle')
        ->set('email', 'dee@example.com')
        ->set('role', 'guest')
        ->set('access_until', melbourneDay(10))
        ->set('role', 'member')
        ->call('send')
        ->assertHasNoErrors();

    expect(Invitation::sole()->access_until)->toBeNull();
});

test('the last day cannot be in the past', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Dee')
        ->set('last_name', 'Pyle')
        ->set('email', 'dee@example.com')
        ->set('role', 'guest')
        ->set('access_until', melbourneDay(-1))
        ->call('send')
        ->assertHasErrors(['access_until']);
});

test('joining as a guest carries the last day onto their place in the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    Group::createAllMembersFor($ensemble);
    Invitation::factory()->withToken('guest-token')->create([
        'ensemble_id' => $ensemble->id,
        'email' => 'dee@example.com',
        'role' => Role::Guest,
        'access_until' => melbourneDay(5),
    ]);

    Livewire::test('pages::invitations.accept', ['token' => 'guest-token'])
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasNoErrors();

    $membership = Membership::where('ensemble_id', $ensemble->id)->where('user_id', User::where('email', 'dee@example.com')->value('id'))->sole();

    expect($membership->access_until->toDateString())->toBe(melbourneDay(5));
});

test('a guest has ended only once their last day has passed', function () {
    $ensemble = Ensemble::factory()->create();

    $membership = fn (Role $role, ?string $until) => Membership::where('user_id', lastDayPerson($ensemble, $role, $until)->id)->sole();

    expect($membership(Role::Guest, melbourneDay(0))->hasEnded('Australia/Melbourne'))->toBeFalse()
        ->and($membership(Role::Guest, melbourneDay(-1))->hasEnded('Australia/Melbourne'))->toBeTrue()
        ->and($membership(Role::Guest, null)->hasEnded('Australia/Melbourne'))->toBeFalse()
        ->and($membership(Role::Member, melbourneDay(-1))->hasEnded('Australia/Melbourne'))->toBeFalse();
});

test('a guest whose last day has passed cannot open that ensemble', function () {
    $home = Ensemble::factory()->create(['name' => 'Home Band']);
    $gig = Ensemble::factory()->create(['name' => 'Gig Band']);
    $guest = lastDayPerson($home, Role::Member);
    $gig->users()->attach($guest, ['role' => Role::Guest, 'access_until' => melbourneDay(-1)]);
    $guest->forceFill(['current_ensemble_id' => $gig->id])->save();

    expect($guest->currentEnsemble()->is($home))->toBeTrue()
        ->and($guest->openEnsembles()->pluck('name')->all())->toBe(['Home Band'])
        ->and($guest->switchEnsemble($gig))->toBeFalse();

    $this->actingAs($guest)
        ->post(route('ensembles.switch', $gig))
        ->assertNotFound();
});

test('a guest whose only ensemble has ended goes home from the Ensemble pages', function () {
    $ensemble = Ensemble::factory()->create();
    $guest = lastDayPerson($ensemble, Role::Guest, melbourneDay(-1));

    $this->actingAs($guest)
        ->get(route('ensemble.members'))
        ->assertRedirect(route('dashboard'));
});

test('a guest with a last day still to come can open the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $guest = lastDayPerson($ensemble, Role::Guest, melbourneDay(0));

    expect($guest->currentEnsemble()->is($ensemble))->toBeTrue();
});

test('ended guests stay on the Members list', function () {
    $ensemble = Ensemble::factory()->create();
    lastDayPerson($ensemble, Role::Guest, melbourneDay(-2), ['first_name' => 'Gil', 'last_name' => 'Gone']);

    $this->actingAs(lastDayPerson($ensemble, Role::Member))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Gil Gone', 'Access ended', 'Guest']);
});

test('admins and moderators see Guest until on the Members list', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    lastDayPerson($ensemble, Role::Guest, melbourneDay(3), ['first_name' => 'Gus', 'last_name' => 'Soon']);

    $this->actingAs(lastDayPerson($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Gus Soon', 'Guest until '.now('Australia/Melbourne')->addDays(3)->format('D j M Y'), 'Guest'])
        ->assertDontSee('Last day');
})->with([Role::Admin, Role::Moderator]);

test('members and guests do not see when a guest\'s access ends', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    lastDayPerson($ensemble, Role::Guest, melbourneDay(3), ['first_name' => 'Gus', 'last_name' => 'Soon']);

    $this->actingAs(lastDayPerson($ensemble, $role))
        ->get(route('ensemble.members'))
        ->assertSee('Gus Soon')
        ->assertDontSee('data-test="guest-until"', false)
        ->assertDontSee('Guest until');
})->with([Role::Member, Role::Guest]);

test('Resend fills in the last day', function () {
    $ensemble = Ensemble::factory()->create();
    $invitation = Invitation::factory()->create([
        'ensemble_id' => $ensemble->id,
        'role' => Role::Guest,
        'access_until' => melbourneDay(4),
    ]);
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::withQueryParams(['resend' => $invitation->id])
        ->test('pages::ensemble.invite')
        ->assertSet('access_until', melbourneDay(4));
});

test('a leftover date is ignored when the role is not guest', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(lastDayPerson($ensemble));

    Livewire::test('pages::ensemble.invite')
        ->set('first_name', 'Dee')
        ->set('last_name', 'Pyle')
        ->set('email', 'dee@example.com')
        ->set('access_until', melbourneDay(-3))
        ->set('role', 'member')
        ->call('send')
        ->assertHasNoErrors();

    expect(Invitation::sole()->access_until)->toBeNull();
});
