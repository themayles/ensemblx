<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

test('the active members stat leaves out guests and shows them as an aside', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);
    adminSectionUser($ensemble, SecLevel::Moderator);
    adminSectionUser($ensemble, SecLevel::Member);
    adminSectionUser($ensemble, SecLevel::Guest);
    adminSectionUser($ensemble, SecLevel::Guest);

    $other = Ensemble::factory()->create();
    adminSectionUser($other, SecLevel::Member);
    adminSectionUser($other, SecLevel::Guest);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertOk()
        ->assertSeeInOrder(['Active members', 'data-test="active-members-count"', '3', 'data-test="guests-aside"', '+ 2 guests'], false);
});

test('the guests aside is singular for one guest and hidden when there are none', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertDontSee('data-test="guests-aside"', false);

    adminSectionUser($ensemble, SecLevel::Guest);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertSee('+ 1 guest', false)
        ->assertDontSee('+ 1 guests', false);
});

test('the admin home does not list members', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminSectionUser($ensemble, SecLevel::Admin);
    $member = adminSectionUser($ensemble, SecLevel::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.index', $ensemble))
        ->assertOk()
        ->assertSee('data-test="active-members-stat"', false)
        ->assertDontSee($member->email);
});
