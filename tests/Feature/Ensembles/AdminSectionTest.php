<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function adminSectionUser(Ensemble $ensemble, SecLevel $seclevel): User
{
    $user = User::factory()->create();
    $ensemble->addMember($user, $seclevel);

    return $user;
}

test('admins and moderators can open the admin section', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $user = adminSectionUser($ensemble, $seclevel);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertOk();
    $this->actingAs($user)->get(route('ensembles.admin.members', $ensemble))->assertOk();
    $this->actingAs($user)->get(route('ensembles.admin.members.invite', $ensemble))->assertOk();
})->with([SecLevel::Admin, SecLevel::Moderator]);

test('members and guests cannot open the admin section', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $user = adminSectionUser($ensemble, $seclevel);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertForbidden();
    $this->actingAs($user)->get(route('ensembles.admin.members', $ensemble))->assertForbidden();
    $this->actingAs($user)->get(route('ensembles.admin.members.invite', $ensemble))->assertForbidden();
})->with([SecLevel::Member, SecLevel::Guest]);

test('people outside the ensemble cannot open its admin section', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $adminElsewhere = adminSectionUser($other, SecLevel::Admin);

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

test('the members page lists the members with their security levels', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);
    $guest = adminSectionUser($ensemble, SecLevel::Guest);
    $outsider = User::factory()->create();

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertOk()
        ->assertSee($admin->email)
        ->assertSee($guest->name)
        ->assertSee($guest->email)
        ->assertSee('Guest')
        ->assertDontSee($outsider->email);
});

test('the members stat counts active members and guests', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);
    adminSectionUser($ensemble, SecLevel::Moderator);
    adminSectionUser($ensemble, SecLevel::Member);
    adminSectionUser($ensemble, SecLevel::Guest);
    adminSectionUser($ensemble, SecLevel::Guest);

    $other = Ensemble::factory()->create();
    adminSectionUser($other, SecLevel::Member);
    adminSectionUser($other, SecLevel::Guest);

    $page = Livewire::actingAs($admin)->test('pages::ensembles.admin.index', ['ensemble' => $ensemble]);

    expect($page->instance()->memberStats)->toBe(['Active members' => 3, 'Guests' => 2]);
    $page->assertSeeInOrder(['Active members', '3', 'Guests', '2'])
        ->assertDontSee('Inactive members');
});

test('the admin home does not list members', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);
    $member = adminSectionUser($ensemble, SecLevel::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertOk()
        ->assertSee('data-test="members-stat"', false)
        ->assertDontSee($member->email);
});
