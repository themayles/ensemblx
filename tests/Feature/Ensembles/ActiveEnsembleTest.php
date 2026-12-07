<?php

use App\Actions\Ensembles\CreateEnsemble;
use App\Actions\Invitations\AcceptInvitation;
use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('registering makes the new ensemble active', function () {
    $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'ensemble_name' => 'Riverside Brass Band',
    ]);

    $user = User::where('email', 'test@example.com')->sole();

    expect($user->active_ensemble_id)->toBe(Ensemble::where('name', 'Riverside Brass Band')->sole()->id);
});

test('creating another ensemble switches to it', function () {
    $user = User::factory()->create();
    $first = (new CreateEnsemble)->create($user, 'First Band');
    $second = (new CreateEnsemble)->create($user, 'Second Band');

    expect($user->fresh()->active_ensemble_id)->toBe($second->id)
        ->and($user->fresh()->active_ensemble_id)->not->toBe($first->id);
});

test('accepting an invitation makes that ensemble active when the user has none', function () {
    $user = User::factory()->create();
    $invitation = Invitation::factory()->create(['email' => $user->email]);

    (new AcceptInvitation)->accept($invitation, $user);

    expect($user->fresh()->active_ensemble_id)->toBe($invitation->ensemble_id);
});

test('accepting an invitation keeps the active ensemble the user already has', function () {
    $user = User::factory()->create();
    $current = (new CreateEnsemble)->create($user, 'Current Band');
    $invitation = Invitation::factory()->create(['email' => $user->email]);

    (new AcceptInvitation)->accept($invitation, $user);

    expect($user->fresh()->active_ensemble_id)->toBe($current->id);
});

test('with no active ensemble set, the ensemble joined first becomes active', function () {
    $user = User::factory()->create();
    $joinedSecond = Ensemble::factory()->create(['name' => 'A Band']);
    $joinedFirst = Ensemble::factory()->create(['name' => 'B Band']);

    $joinedFirst->addMember($user, SecLevel::Member);
    $this->travel(1)->minutes();
    $joinedSecond->addMember($user, SecLevel::Member);

    expect($user->active_ensemble_id)->toBeNull()
        ->and($user->currentEnsemble()?->id)->toBe($joinedFirst->id)
        ->and($user->fresh()->active_ensemble_id)->toBe($joinedFirst->id);
});

test('an active ensemble the user has left is replaced by the ensemble joined first', function () {
    $user = User::factory()->create();
    $kept = Ensemble::factory()->create();
    $left = Ensemble::factory()->create();
    $kept->addMember($user, SecLevel::Member);
    $left->addMember($user, SecLevel::Member);
    $user->switchEnsemble($left);

    $left->removeMember($user);

    expect($user->currentEnsemble()?->id)->toBe($kept->id)
        ->and($user->fresh()->active_ensemble_id)->toBe($kept->id);
});

test('an active ensemble that is deleted is replaced by the ensemble joined first', function () {
    $user = User::factory()->create();
    $kept = Ensemble::factory()->create();
    $deleted = Ensemble::factory()->create();
    $kept->addMember($user, SecLevel::Member);
    $deleted->addMember($user, SecLevel::Member);
    $user->switchEnsemble($deleted);

    $deleted->delete();

    expect($user->fresh()->currentEnsemble()?->id)->toBe($kept->id);
});

test('a user in no ensemble has no active ensemble', function () {
    $user = User::factory()->create();

    expect($user->currentEnsemble())->toBeNull()
        ->and($user->fresh()->active_ensemble_id)->toBeNull();
});

test('the active ensemble is checked against membership on every page', function () {
    $user = User::factory()->create();
    $kept = Ensemble::factory()->create(['name' => 'Kept Band']);
    $left = Ensemble::factory()->create(['name' => 'Left Band']);
    $kept->addMember($user, SecLevel::Member);
    $left->addMember($user, SecLevel::Admin);
    $left->addMember(User::factory()->create(), SecLevel::Admin);
    $user->switchEnsemble($left);

    $left->removeMember($user);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Kept Band')
        ->assertDontSee('Left Band');

    expect($user->fresh()->active_ensemble_id)->toBe($kept->id);
});

test('a member can switch to another of their ensembles and is taken to the dashboard', function (SecLevel $seclevel) {
    $user = User::factory()->create();
    $first = (new CreateEnsemble)->create($user, 'First Band');
    $other = Ensemble::factory()->create();
    $other->addMember($user, $seclevel);

    $this->actingAs($user)->post(route('ensembles.switch', $other))
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->active_ensemble_id)->toBe($other->id);
})->with(SecLevel::cases());

test('nobody can switch to an ensemble they do not belong to', function () {
    $user = User::factory()->create();
    $mine = (new CreateEnsemble)->create($user, 'Mine');
    $notMine = Ensemble::factory()->create();

    $this->actingAs($user)->post(route('ensembles.switch', $notMine))
        ->assertForbidden();

    expect($user->fresh()->active_ensemble_id)->toBe($mine->id);
});

test('a super admin cannot switch to an ensemble they do not belong to', function () {
    $user = User::factory()->create(['is_super_admin' => true]);
    $notMine = Ensemble::factory()->create();

    $this->actingAs($user)->post(route('ensembles.switch', $notMine))
        ->assertForbidden();

    expect($user->fresh()->active_ensemble_id)->toBeNull();
});

test('people who are not logged in cannot switch', function () {
    $ensemble = Ensemble::factory()->create();

    $this->post(route('ensembles.switch', $ensemble))->assertRedirect(route('login'));
});

test('the switch route is under /app', function () {
    $ensemble = Ensemble::factory()->create();

    expect(route('ensembles.switch', $ensemble, absolute: false))->toBe("/app/ensembles/{$ensemble->id}/switch");
});

test('the dashboard shows the active ensemble and follows a switch', function () {
    $user = User::factory()->create();
    (new CreateEnsemble)->create($user, 'First Band');
    (new CreateEnsemble)->create($user, 'Second Band');
    $first = Ensemble::where('name', 'First Band')->sole();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="dashboard-active-ensemble"', 'Second Band'], false);

    $this->actingAs($user)->post(route('ensembles.switch', $first));

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="dashboard-active-ensemble"', 'First Band'], false);
});
