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

test('an admin of an ensemble can open the create ensemble page', function () {
    $this->actingAs(userWithSecLevel(SecLevel::Admin))
        ->get(route('ensembles.create'))
        ->assertOk();
});

test('the create ensemble page is under /app', function () {
    expect(route('ensembles.create', absolute: false))->toBe('/app/ensembles/create');
});

test('moderators, members and guests cannot open the create ensemble page', function (SecLevel $seclevel) {
    $this->actingAs(userWithSecLevel($seclevel))
        ->get(route('ensembles.create'))
        ->assertForbidden();
})->with([SecLevel::Moderator, SecLevel::Member, SecLevel::Guest]);

test('a user in no ensemble cannot open the create ensemble page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertForbidden();
});

test('the super admin can open the create ensemble page', function () {
    $this->actingAs(User::factory()->create(['is_super_admin' => true]))
        ->get(route('ensembles.create'))
        ->assertOk();
});

test('guests are sent to log in', function () {
    $this->get(route('ensembles.create'))->assertRedirect(route('login'));
});

test('an admin creates an ensemble and becomes its admin', function () {
    $user = userWithSecLevel(SecLevel::Admin);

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
});

test('the creator\'s other memberships are unchanged', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $first->addMember($user, SecLevel::Admin);
    $played = Ensemble::factory()->create();
    $played->addMember($user, SecLevel::Member);

    Livewire::actingAs($user)
        ->test('pages::ensembles.create')
        ->set('name', 'Third Band')
        ->call('create');

    expect($first->secLevelOf($user))->toBe(SecLevel::Admin)
        ->and($played->secLevelOf($user))->toBe(SecLevel::Member);
});

test('a non admin cannot create an ensemble even by calling the action directly', function (SecLevel $seclevel) {
    Livewire::actingAs(userWithSecLevel($seclevel))
        ->test('pages::ensembles.create')
        ->set('name', 'Sneaky Band')
        ->call('create')
        ->assertForbidden();

    expect(Ensemble::where('name', 'Sneaky Band')->exists())->toBeFalse();
})->with([SecLevel::Moderator, SecLevel::Member, SecLevel::Guest]);

test('the ensemble name is required and at most 255 characters', function (string $name) {
    Livewire::actingAs(userWithSecLevel(SecLevel::Admin))
        ->test('pages::ensembles.create')
        ->set('name', $name)
        ->call('create')
        ->assertHasErrors('name');

    expect(Ensemble::count())->toBe(1);
})->with(['empty' => '', 'too long' => str_repeat('a', 256)]);

test('the sidebar shows create ensemble only to admins', function () {
    $this->actingAs(userWithSecLevel(SecLevel::Admin))
        ->get(route('dashboard'))
        ->assertSee(route('ensembles.create'));

    $this->actingAs(userWithSecLevel(SecLevel::Moderator))
        ->get(route('dashboard'))
        ->assertDontSee(route('ensembles.create'));
});
