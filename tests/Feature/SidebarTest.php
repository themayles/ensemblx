<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the sidebar shows the active ensemble name above the platform links', function () {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['name' => 'Sidebar Band']);
    $ensemble->addMember($user, Role::Admin);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['Sidebar Band', 'Platform', 'Dashboard']);
});

test('every member sees the name of their ensemble in the sidebar', function (Role $role) {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['name' => 'Every Member Band']);
    $ensemble->addMember($user, $role);
    Ensemble::factory()->create(['name' => 'Not Mine Band']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Every Member Band')
        ->assertDontSee('Not Mine Band');
})->with([
    'admin' => Role::Admin,
    'moderator' => Role::Moderator,
    'member' => Role::Member,
    'guest' => Role::Guest,
]);

test('a member of one ensemble sees its name, not a switcher', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Only Band'])->addMember($user, Role::Member);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('data-test="ensemble-name"', false)
        ->assertDontSee('data-test="ensemble-switcher"', false);
});

test('a member of several ensembles gets a switcher listing all of them', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create(['name' => 'First Band']);
    $second = Ensemble::factory()->create(['name' => 'Second Band']);
    $first->addMember($user, Role::Member);
    $second->addMember($user, Role::Guest);
    Ensemble::factory()->create(['name' => 'Not Mine Band']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('data-test="ensemble-switcher"', false)
        ->assertSee(route('ensembles.switch', $first))
        ->assertSee(route('ensembles.switch', $second))
        ->assertSee('Second Band')
        ->assertDontSee('Not Mine Band');
});

test('a user in no ensemble sees no ensemble name or switcher', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="ensemble-name"', false)
        ->assertDontSee('data-test="ensemble-switcher"', false);
});

test('the admin link shows only when the user is admin or moderator of the active ensemble', function (Role $role, bool $sees) {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember($user, $role);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $sees
        ? $response->assertSee(route('ensembles.admin.members', $ensemble))
        : $response->assertDontSee(route('ensembles.admin.members', $ensemble));
})->with([
    'admin' => [Role::Admin, true],
    'moderator' => [Role::Moderator, true],
    'member' => [Role::Member, false],
    'guest' => [Role::Guest, false],
]);

test('the admin link follows the active ensemble', function () {
    $user = User::factory()->create();
    $administered = Ensemble::factory()->create();
    $played = Ensemble::factory()->create();
    $administered->addMember($user, Role::Admin);
    $played->addMember($user, Role::Member);

    $user->switchEnsemble($played);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertDontSee(route('ensembles.admin.members', $administered))
        ->assertDontSee(route('ensembles.admin.members', $played));

    $user->switchEnsemble($administered);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee(route('ensembles.admin.members', $administered));
});

test('a super admin sees the admin link for their active ensemble whatever their role', function () {
    $user = User::factory()->create(['is_super_admin' => true]);
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember($user, Role::Guest);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee(route('ensembles.admin.members', $ensemble));
});

test('there is one admin link and it comes after the dashboard', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();
    $first->addMember($user, Role::Admin);
    $second->addMember($user, Role::Admin);
    $user->switchEnsemble($first);

    $response = $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['Platform', 'Dashboard', 'Admin', route('ensembles.admin.index', $first), route('ensembles.admin.members', $first)])
        ->assertDontSee(route('ensembles.admin.index', $second))
        ->assertDontSee(route('ensembles.admin.members', $second));

    // Flux renders the expandable group's links twice (inline and as a flyout for the collapsed sidebar),
    // so count the Admin menu itself rather than its links.
    expect(substr_count($response->getContent(), 'data-test="admin-menu"'))->toBe(1);
});

test('the admin menu holds the admin overview and members pages', function () {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember($user, Role::Admin);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('data-test="admin-menu"', false)
        ->assertSeeInOrder(['Overview', 'Members'])
        ->assertSee(route('ensembles.admin.index', $ensemble))
        ->assertSee(route('ensembles.admin.members', $ensemble));
});
