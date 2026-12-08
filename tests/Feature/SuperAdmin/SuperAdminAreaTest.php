<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function superAdminAreaUser(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_super_admin' => true])->save();

    return $user;
}

test('the super admin can open both super admin pages', function () {
    $this->actingAs(superAdminAreaUser());

    $this->get(route('super-admin.ensembles'))->assertOk();
    $this->get(route('super-admin.members'))->assertOk();
});

test('the super admin pages live under the app prefix', function () {
    expect(route('super-admin.ensembles', absolute: false))->toBe('/app/super-admin/ensembles')
        ->and(route('super-admin.members', absolute: false))->toBe('/app/super-admin/members');
});

test('nobody else can open the super admin pages, whatever their role', function (Role $role) {
    $user = User::factory()->create();
    Ensemble::factory()->create()->addMember($user, $role);

    $this->actingAs($user)->get(route('super-admin.ensembles'))->assertForbidden();
    $this->actingAs($user)->get(route('super-admin.members'))->assertForbidden();
})->with([Role::Admin, Role::Moderator, Role::Member, Role::Guest]);

test('a user in no ensemble cannot open the super admin pages', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('super-admin.ensembles'))->assertForbidden();
    $this->get(route('super-admin.members'))->assertForbidden();
});

test('guests are sent to log in', function () {
    $this->get(route('super-admin.ensembles'))->assertRedirect(route('login'));
    $this->get(route('super-admin.members'))->assertRedirect(route('login'));
});

test('the ensembles page lists every ensemble with its member count', function () {
    $brass = Ensemble::factory()->create(['name' => 'Brass Band']);
    $brass->addMember(User::factory()->create(), Role::Admin);
    $brass->addMember(User::factory()->create(), Role::Member);
    $brass->addMember(User::factory()->create(), Role::Guest);
    Ensemble::factory()->create(['name' => 'String Quartet'])->addMember(User::factory()->create(), Role::Admin);

    $this->actingAs(superAdminAreaUser())->get(route('super-admin.ensembles'))
        ->assertSeeInOrder(['Brass Band', '3', 'String Quartet', '1'])
        ->assertSee('2 ensembles');
});

test('the members page lists every person with their contact details, ensembles and roles', function () {
    $brass = Ensemble::factory()->create(['name' => 'Brass Band']);
    $quartet = Ensemble::factory()->create(['name' => 'String Quartet']);

    $ann = User::factory()->create(['name' => 'Ann Player', 'email' => 'ann@example.com', 'phone' => '01234 567890', 'town' => 'Leeds']);
    $brass->addMember($ann, Role::Admin);
    $brass->setMemberCommittee($ann, true);
    $quartet->addMember($ann, Role::Guest);

    $bob = User::factory()->create(['name' => 'Bob Player']);
    $quartet->addMember($bob, Role::Member);
    $quartet->addMember(User::factory()->create(), Role::Admin);
    $quartet->setMemberActive($bob, false);

    User::factory()->create(['name' => 'Cat Nobody']);

    $this->actingAs(superAdminAreaUser())->get(route('super-admin.members'))
        ->assertSeeInOrder(['Ann Player', 'ann@example.com', '01234 567890', 'Leeds', 'Brass Band', 'Admin', 'Committee', 'String Quartet', 'Guest'])
        ->assertSeeInOrder(['Bob Player', 'String Quartet', 'Member', 'Inactive'])
        ->assertSeeInOrder(['Cat Nobody', 'None']);
});

test('only the super admin sees the super admin menu', function () {
    $this->actingAs(superAdminAreaUser())->get(route('dashboard'))
        ->assertSee('data-test="super-admin-menu"', false)
        ->assertSee(route('super-admin.ensembles'))
        ->assertSee(route('super-admin.members'));

    $admin = User::factory()->create();
    Ensemble::factory()->create()->addMember($admin, Role::Admin);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee('data-test="super-admin-menu"', false)
        ->assertDontSee(route('super-admin.ensembles'));
});
