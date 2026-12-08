<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function adminSectionUser(Ensemble $ensemble, Role $role): User
{
    $user = User::factory()->create();
    $ensemble->addMember($user, $role);

    return $user;
}

test('admins and moderators can open the admin section', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $user = adminSectionUser($ensemble, $role);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertOk();
    $this->actingAs($user)->get(route('ensembles.admin.members', $ensemble))->assertOk();
    $this->actingAs($user)->get(route('ensembles.admin.members.invite', $ensemble))->assertOk();
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot open the admin section', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $user = adminSectionUser($ensemble, $role);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertForbidden();
    $this->actingAs($user)->get(route('ensembles.admin.members', $ensemble))->assertForbidden();
    $this->actingAs($user)->get(route('ensembles.admin.members.invite', $ensemble))->assertForbidden();
})->with([Role::Member, Role::Guest]);

test('people outside the ensemble cannot open its admin section', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $adminElsewhere = adminSectionUser($other, Role::Admin);

    $this->actingAs($adminElsewhere)->get(route('ensembles.admin.members', $ensemble))->assertForbidden();
});

test('guests are sent to log in', function () {
    $ensemble = Ensemble::factory()->create();

    $this->get(route('ensembles.admin.members', $ensemble))->assertRedirect(route('login'));
});

test('the super admin can open any admin section', function () {
    $ensemble = Ensemble::factory()->create();
    $superAdmin = User::factory()->create(['is_super_admin' => true]);

    $this->actingAs($superAdmin)->get(route('ensembles.admin.members', $ensemble))->assertOk();
});

test('the members page lists the members with their roles', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, Role::Admin);
    $guest = adminSectionUser($ensemble, Role::Guest);
    $outsider = User::factory()->create();

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertOk()
        ->assertSee($admin->name)
        ->assertSee($guest->name)
        ->assertSee('Guest')
        ->assertDontSee($outsider->name);
});

test('the members stat counts active members and guests', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, Role::Admin);
    adminSectionUser($ensemble, Role::Moderator);
    adminSectionUser($ensemble, Role::Member);
    adminSectionUser($ensemble, Role::Guest);
    adminSectionUser($ensemble, Role::Guest);

    $other = Ensemble::factory()->create();
    adminSectionUser($other, Role::Member);
    adminSectionUser($other, Role::Guest);

    $page = Livewire::actingAs($admin)->test('pages::ensembles.admin.index', ['ensemble' => $ensemble]);

    expect($page->instance()->memberStats)->toBe(['Active members' => 3, 'Guests' => 2]);
    $page->assertSeeInOrder(['Active members', '3', 'Guests', '2'])
        ->assertDontSee('Inactive members');
});

test('the admin home does not list members', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, Role::Admin);
    $member = adminSectionUser($ensemble, Role::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertOk()
        ->assertSee('data-test="members-stat"', false)
        ->assertDontSee($member->email);
});
