<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function userWithSecLevel(SecLevel $seclevel): User
{
    $user = User::factory()->create();
    Ensemble::factory()->create()->addMember($user, $seclevel);

    return $user;
}

test('the create ensemble page is under /app', function () {
    expect(route('ensembles.create', absolute: false))->toBe('/app/ensembles/create');
});

test('anyone logged in can open the create ensemble page, whatever their security level', function (SecLevel $seclevel) {
    $this->actingAs(userWithSecLevel($seclevel))
        ->get(route('ensembles.create'))
        ->assertOk();
})->with(SecLevel::cases());

test('a user in no ensemble can open the create ensemble page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertOk();
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensembles.create'))->assertRedirect(route('login'));
});

test('anyone logged in can create an ensemble and becomes its admin', function (SecLevel $seclevel) {
    $user = userWithSecLevel($seclevel);

    Livewire::actingAs($user)
        ->test('pages::ensembles.create')
        ->set('name', 'Second Band')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $ensemble = Ensemble::where('name', 'Second Band')->sole();

    expect($ensemble->users)->toHaveCount(1)
        ->and($ensemble->secLevelOf($user))->toBe(SecLevel::Admin)
        ->and($user->ensembles()->count())->toBe(2);
})->with(SecLevel::cases());

test('the creator\'s other memberships are unchanged', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $first->addMember($user, SecLevel::Admin);
    $played = Ensemble::factory()->create();
    $played->addMember($user, SecLevel::Guest);

    Livewire::actingAs($user)
        ->test('pages::ensembles.create')
        ->set('name', 'Third Band')
        ->call('create');

    expect($first->secLevelOf($user))->toBe(SecLevel::Admin)
        ->and($played->secLevelOf($user))->toBe(SecLevel::Guest);
});

test('the ensemble name is required and at most 255 characters', function (string $name) {
    Livewire::actingAs(userWithSecLevel(SecLevel::Member))
        ->test('pages::ensembles.create')
        ->set('name', $name)
        ->call('create')
        ->assertHasErrors('name');

    expect(Ensemble::count())->toBe(1);
})->with(['empty' => '', 'too long' => str_repeat('a', 256)]);

test('the dashboard invites everyone to create another ensemble', function (SecLevel $seclevel) {
    $this->actingAs(userWithSecLevel($seclevel))
        ->get(route('dashboard'))
        ->assertSee('Loving ensemblx? Create a space for your other ensemble(s).')
        ->assertSee(route('ensembles.create'));
})->with(SecLevel::cases());
