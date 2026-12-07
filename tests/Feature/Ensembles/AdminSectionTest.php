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

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))
        ->assertRedirect(route('ensembles.admin.members', $ensemble));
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

test('the sidebar links to the admin section only where the user is admin or moderator', function () {
    $user = User::factory()->create();
    $administered = Ensemble::factory()->create(['name' => 'Moderated Band']);
    $played = Ensemble::factory()->create(['name' => 'Played Band']);
    $administered->addMember($user, SecLevel::Moderator);
    $played->addMember($user, SecLevel::Member);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee(route('ensembles.admin.members', $administered))
        ->assertDontSee(route('ensembles.admin.members', $played));
});
