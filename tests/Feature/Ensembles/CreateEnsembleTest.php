<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function userWithRole(Role $role): User
{
    $user = User::factory()->create();
    Ensemble::factory()->create()->addMember($user, $role);

    return $user;
}

test('the create ensemble page is under /app', function () {
    expect(route('ensembles.create', absolute: false))->toBe('/app/ensembles/create');
});

test('anyone logged in can open the create ensemble page, whatever their role', function (Role $role) {
    $this->actingAs(userWithRole($role))
        ->get(route('ensembles.create'))
        ->assertOk();
})->with(Role::cases());

test('a user in no ensemble can open the create ensemble page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertOk();
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensembles.create'))->assertRedirect(route('login'));
});

test('anyone logged in can create an ensemble and becomes its admin', function (Role $role) {
    $user = userWithRole($role);

    Livewire::actingAs($user)
        ->test('pages::ensembles.create')
        ->set('name', 'Second Band')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $ensemble = Ensemble::where('name', 'Second Band')->sole();

    expect($ensemble->users)->toHaveCount(1)
        ->and($ensemble->roleOf($user))->toBe(Role::Admin)
        ->and($user->ensembles()->count())->toBe(2);
})->with(Role::cases());

test('the creator\'s other memberships are unchanged', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $first->addMember($user, Role::Admin);
    $played = Ensemble::factory()->create();
    $played->addMember($user, Role::Guest);

    Livewire::actingAs($user)
        ->test('pages::ensembles.create')
        ->set('name', 'Third Band')
        ->call('create');

    expect($first->roleOf($user))->toBe(Role::Admin)
        ->and($played->roleOf($user))->toBe(Role::Guest);
});

test('the ensemble name is required and at most 255 characters', function (string $name) {
    Livewire::actingAs(userWithRole(Role::Member))
        ->test('pages::ensembles.create')
        ->set('name', $name)
        ->call('create')
        ->assertHasErrors('name');

    expect(Ensemble::count())->toBe(1);
})->with(['empty' => '', 'too long' => str_repeat('a', 256)]);

test('the dashboard invites everyone to create another ensemble', function (Role $role) {
    $this->actingAs(userWithRole($role))
        ->get(route('dashboard'))
        ->assertSee('Loving ensemblx? Create a space for your other ensemble(s).')
        ->assertSee(route('ensembles.create'));
})->with(Role::cases());
