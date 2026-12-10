<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function memberOf(User $user, string $name, Role $role = Role::Member): Ensemble
{
    $ensemble = Ensemble::factory()->create(['name' => $name]);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $ensemble;
}

test('someone in one ensemble sees its name, not a menu', function () {
    $user = User::factory()->create();
    memberOf($user, 'Northside Concert Band');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Northside Concert Band')
        ->assertDontSee('data-test="ensemble-menu-button"', false);
});

test('someone in two or more ensembles gets a menu listing them all', function () {
    $user = User::factory()->create();
    memberOf($user, 'Northside Concert Band');
    memberOf($user, 'Bayside Big Band');
    memberOf($user, 'Coburg Community Choir');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="ensemble-menu-button"', false)
        ->assertSee('Your ensembles')
        ->assertSeeInOrder(['Bayside Big Band', 'Coburg Community Choir', 'Northside Concert Band'])
        ->assertSeeInOrder(['data-test="ensemble-menu-button"', 'data-test="account-menu-button"'], false);
});

test('the menu does not list ensembles the person is not in', function () {
    $user = User::factory()->create();
    memberOf($user, 'Northside Concert Band');
    memberOf($user, 'Bayside Big Band');
    Ensemble::factory()->create(['name' => 'Someone Elses Orchestra']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertDontSee('Someone Elses Orchestra');
});

test('the menu ticks the ensemble being looked at and offers the others', function () {
    $user = User::factory()->create();
    $northside = memberOf($user, 'Northside Concert Band');
    $bayside = memberOf($user, 'Bayside Big Band');
    $user->switchEnsemble($northside);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee(route('ensembles.switch', $bayside))
        ->assertDontSee(route('ensembles.switch', $northside));
});

test('picking an ensemble makes it the current one and goes home', function () {
    $user = User::factory()->create();
    $northside = memberOf($user, 'Northside Concert Band');
    memberOf($user, 'Bayside Big Band');

    expect($user->currentEnsemble()->name)->toBe('Bayside Big Band');

    $this->actingAs($user)
        ->post(route('ensembles.switch', $northside))
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->current_ensemble_id)->toBe($northside->id)
        ->and($user->fresh()->currentEnsemble()->name)->toBe('Northside Concert Band');
});

test('the pick is remembered after logging out and back in', function () {
    $user = User::factory()->create();
    $northside = memberOf($user, 'Northside Concert Band');
    memberOf($user, 'Bayside Big Band');

    $this->actingAs($user)->post(route('ensembles.switch', $northside));
    $this->post(route('logout'));

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="current-ensemble"', 'Northside Concert Band'], false);
});

test('nobody can switch to an ensemble they are not in', function () {
    $user = User::factory()->create();
    memberOf($user, 'Northside Concert Band');
    $other = Ensemble::factory()->create(['name' => 'Someone Elses Orchestra']);

    $this->actingAs($user)
        ->post(route('ensembles.switch', $other))
        ->assertNotFound();

    expect($user->fresh()->current_ensemble_id)->toBeNull();
});

test('guests cannot switch ensembles', function () {
    $ensemble = Ensemble::factory()->create();

    $this->post(route('ensembles.switch', $ensemble))
        ->assertRedirect(route('login'));
});

test('the switch address lives under /app', function () {
    $ensemble = Ensemble::factory()->create();

    expect(route('ensembles.switch', $ensemble, absolute: false))->toBe("/app/ensembles/{$ensemble->id}/switch");
});

test('leaving the picked ensemble falls back to the newest joined', function () {
    $user = User::factory()->create();
    $northside = memberOf($user, 'Northside Concert Band');
    $this->travel(1)->minutes();
    memberOf($user, 'Bayside Big Band');
    $user->switchEnsemble($northside);

    $northside->users()->detach($user);

    expect($user->fresh()->currentEnsemble()->name)->toBe('Bayside Big Band');
});

test('starting another ensemble makes it the current one', function () {
    $user = User::factory()->create();
    $northside = memberOf($user, 'Northside Concert Band', Role::Admin);
    memberOf($user, 'Bayside Big Band');
    $user->switchEnsemble($northside);

    $this->actingAs($user);

    Livewire::test('pages::ensembles.create')
        ->set('ensemble_name', 'Bendigo Big Band')
        ->set('ensemble_type', 'big_band')
        ->set('town', 'Bendigo')
        ->call('create')
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->currentEnsemble()->name)->toBe('Bendigo Big Band');
});
