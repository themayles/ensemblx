<?php

use App\Enums\Role;
use App\Exceptions\LastAdminException;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function managedMember(Ensemble $ensemble, Role $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->addMember($user, $role);

    return $user;
}

function membershipOf(Ensemble $ensemble, User $user): mixed
{
    return $ensemble->users()->find($user->id)?->membership;
}

function membersPage(User $actor, Ensemble $ensemble): mixed
{
    return Livewire::actingAs($actor)->test('pages::ensembles.admin.members', ['ensemble' => $ensemble]);
}

// Status

test('memberships are active by default', function () {
    $ensemble = Ensemble::factory()->create();
    $member = managedMember($ensemble, Role::Member);

    expect(membershipOf($ensemble, $member)->is_active)->toBeTrue();
});

test('an admin can make a member inactive and reactivate them', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);

    membersPage($admin, $ensemble)->call('makeInactive', $member->id)->assertHasNoErrors();
    expect(membershipOf($ensemble, $member)->is_active)->toBeFalse();

    membersPage($admin, $ensemble)->call('reactivate', $member->id);
    expect(membershipOf($ensemble, $member)->is_active)->toBeTrue();
});

test('the members list shows each status', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin, ['name' => 'Alice']);
    $member = managedMember($ensemble, Role::Member, ['name' => 'Bob']);
    $ensemble->setMemberActive($member, false);

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertSeeInOrder(['Alice', 'Active', 'Bob', 'Inactive']);
});

test('the members stat splits active and inactive members and counts active guests', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    managedMember($ensemble, Role::Member);
    $inactiveMember = managedMember($ensemble, Role::Member);
    $inactiveModerator = managedMember($ensemble, Role::Moderator);
    $inactiveGuest = managedMember($ensemble, Role::Guest);
    managedMember($ensemble, Role::Guest);
    $ensemble->setMemberActive($inactiveMember, false);
    $ensemble->setMemberActive($inactiveModerator, false);
    $ensemble->setMemberActive($inactiveGuest, false);

    $page = Livewire::actingAs($admin)->test('pages::ensembles.admin.index', ['ensemble' => $ensemble]);

    expect($page->instance()->memberStats)->toBe(['Active members' => 2, 'Inactive members' => 2, 'Guests' => 1]);
    $page->assertSeeInOrder(['Active members', 'Inactive members', 'Guests']);
});

test('members stat figures of zero are not shown', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);

    $page = Livewire::actingAs($admin)->test('pages::ensembles.admin.index', ['ensemble' => $ensemble]);

    expect($page->instance()->memberStats)->toBe(['Active members' => 1]);
    $page->assertDontSee('Inactive members')->assertDontSee('Guests');
});

// Last active admin

test('the last active admin cannot be made inactive', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);

    expect(fn () => $ensemble->setMemberActive($admin, false))->toThrow(LastAdminException::class);
    expect(membershipOf($ensemble, $admin)->is_active)->toBeTrue();

    membersPage($admin, $ensemble)->call('makeInactive', $admin->id);
    expect(membershipOf($ensemble, $admin)->is_active)->toBeTrue();
});

test('an inactive admin does not count as another admin', function () {
    $ensemble = Ensemble::factory()->create();
    $active = managedMember($ensemble, Role::Admin);
    $inactive = managedMember($ensemble, Role::Admin);
    $ensemble->setMemberActive($inactive, false);

    expect(fn () => $ensemble->changeRole($active, Role::Member))->toThrow(LastAdminException::class)
        ->and(fn () => $ensemble->removeMember($active))->toThrow(LastAdminException::class)
        ->and(fn () => $ensemble->setMemberActive($active, false))->toThrow(LastAdminException::class);
});

test('an inactive admin can be removed while an active admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $inactive = managedMember($ensemble, Role::Admin);
    $ensemble->setMemberActive($inactive, false);

    $ensemble->removeMember($inactive);

    expect(membershipOf($ensemble, $inactive))->toBeNull();
});

test('an admin can be made inactive when another active admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $second = managedMember($ensemble, Role::Admin);

    $ensemble->setMemberActive($second, false);

    expect(membershipOf($ensemble, $second)->is_active)->toBeFalse();
});

// Role and committee

test('an admin can change a member role', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);

    membersPage($admin, $ensemble)->call('changeRole', $member->id, Role::Admin->value);

    expect(membershipOf($ensemble, $member)->role)->toBe(Role::Admin);
});

test('a moderator cannot make anyone an admin', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $moderator = managedMember($ensemble, Role::Moderator);
    $member = managedMember($ensemble, Role::Member);

    membersPage($moderator, $ensemble)->call('changeRole', $member->id, Role::Admin->value)->assertForbidden();

    expect(membershipOf($ensemble, $member)->role)->toBe(Role::Member);
});

test('a moderator can change a member to any level below admin', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $moderator = managedMember($ensemble, Role::Moderator);
    $member = managedMember($ensemble, Role::Member);

    membersPage($moderator, $ensemble)->call('changeRole', $member->id, Role::Guest->value);

    expect(membershipOf($ensemble, $member)->role)->toBe(Role::Guest);
});

test('a moderator cannot manage an admin', function (string $method, array $args) {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    managedMember($ensemble, Role::Admin);
    $moderator = managedMember($ensemble, Role::Moderator);

    membersPage($moderator, $ensemble)->call($method, $admin->id, ...$args)->assertForbidden();

    $membership = membershipOf($ensemble, $admin);
    expect($membership->role)->toBe(Role::Admin)
        ->and($membership->is_active)->toBeTrue()
        ->and($membership->is_committee)->toBeFalse();
})->with([
    'make inactive' => ['makeInactive', []],
    'change level' => ['changeRole', [Role::Member->value]],
    'committee' => ['setCommittee', [true]],
    'remove' => ['removeMember', []],
]);

test('the last admin cannot demote themselves from the members page', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);

    membersPage($admin, $ensemble)->call('changeRole', $admin->id, Role::Member->value);

    expect(membershipOf($ensemble, $admin)->role)->toBe(Role::Admin);
});

test('an admin who demotes themselves is sent to the dashboard', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $admin = managedMember($ensemble, Role::Admin);

    membersPage($admin, $ensemble)->call('changeRole', $admin->id, Role::Member->value)
        ->assertRedirect(route('dashboard'));
});

test('an admin can put a member on and off the committee', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);

    membersPage($admin, $ensemble)->call('setCommittee', $member->id, true);
    expect(membershipOf($ensemble, $member)->is_committee)->toBeTrue();

    membersPage($admin, $ensemble)->call('setCommittee', $member->id, false);
    expect(membershipOf($ensemble, $member)->is_committee)->toBeFalse();
});

// Remove

test('removing a member keeps their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);

    membersPage($admin, $ensemble)->call('removeMember', $member->id);

    expect(membershipOf($ensemble, $member))->toBeNull()
        ->and(User::find($member->id))->not->toBeNull();
});

test('a member removed from their only ensemble is left with no ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);
    $member->switchEnsemble($ensemble);

    membersPage($admin, $ensemble)->call('removeMember', $member->id);

    $member->refresh();
    expect($member->currentEnsemble())->toBeNull();
    $this->actingAs($member)->get(route('dashboard'))->assertOk();
});

test('actions only reach members of this ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $other = Ensemble::factory()->create();
    $outsider = managedMember($other, Role::Member);

    membersPage($admin, $ensemble)->call('removeMember', $outsider->id)->assertNotFound();

    expect(membershipOf($other, $outsider))->not->toBeNull();
});

test('members and guests cannot use the actions', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $actor = managedMember($ensemble, $role);
    $target = managedMember($ensemble, Role::Member);

    membersPage($actor, $ensemble)->call('removeMember', $target->id)->assertForbidden();

    expect(membershipOf($ensemble, $target))->not->toBeNull();
})->with([Role::Member, Role::Guest]);

test('the super admin can manage members of any ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);
    $superAdmin = User::factory()->create(['is_super_admin' => true]);

    membersPage($superAdmin, $ensemble)->call('makeInactive', $member->id);

    expect(membershipOf($ensemble, $member)->is_active)->toBeFalse();
});

// The super admin's own membership

test('nobody else can manage the super admin', function (Role $role, string $method, array $args) {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $actor = managedMember($ensemble, $role);
    $superAdmin = managedMember($ensemble, Role::Admin, ['is_super_admin' => true]);

    membersPage($actor, $ensemble)->call($method, $superAdmin->id, ...$args)->assertForbidden();

    $membership = membershipOf($ensemble, $superAdmin);
    expect($membership)->not->toBeNull()
        ->and($membership->role)->toBe(Role::Admin)
        ->and($membership->is_active)->toBeTrue();
})->with([Role::Admin, Role::Moderator])->with([
    'make inactive' => ['makeInactive', []],
    'change role' => ['changeRole', [Role::Member->value]],
    'remove' => ['removeMember', []],
]);

test('the members list shows no actions for the super admin', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $superAdmin = managedMember($ensemble, Role::Member, ['is_super_admin' => true]);

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertSee($superAdmin->name)
        ->assertDontSee('data-test="member-actions-'.$superAdmin->id.'"', false)
        ->assertSee('data-test="member-actions-'.$admin->id.'"', false);
});

test('the super admin can still manage their own membership', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $superAdmin = managedMember($ensemble, Role::Admin, ['is_super_admin' => true]);

    membersPage($superAdmin, $ensemble)->call('changeRole', $superAdmin->id, Role::Member->value);

    expect(membershipOf($ensemble, $superAdmin)->role)->toBe(Role::Member);
});

// Member page

test('names on the members list link to the member page', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertSee(route('ensembles.admin.members.show', [$ensemble, $member]));
});

test('the members list shows a committee icon only for committee members', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $committee = managedMember($ensemble, Role::Member);
    $ensemble->setMemberCommittee($committee, true);
    $other = managedMember($ensemble, Role::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertOk()
        ->assertSee('data-test="committee-icon-'.$committee->id.'"', false)
        ->assertDontSee('data-test="committee-icon-'.$other->id.'"', false)
        ->assertDontSee('data-test="committee-icon-'.$admin->id.'"', false)
        ->assertSee('aria-label="Committee"', false);
});

test('the member page shows all their information', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Moderator, ['phone' => '07700 900123', 'town' => 'Harrogate']);
    $ensemble->setMemberCommittee($member, true);
    $ensemble->setMemberActive($member, false);

    $this->actingAs($admin)->get(route('ensembles.admin.members.show', [$ensemble, $member]))
        ->assertOk()
        ->assertSee($member->name)
        ->assertSee($member->email)
        ->assertSee('07700 900123')
        ->assertSee('Harrogate')
        ->assertSeeInOrder(['Role', 'Moderator'])
        ->assertSeeInOrder(['Committee', 'Yes'])
        ->assertSeeInOrder(['Status', 'Inactive'])
        ->assertSeeInOrder(['Joined', membershipOf($ensemble, $member)->created_at->toFormattedDateString()]);
});

test('the member page is only for admins and moderators', function (Role $role, int $status) {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $viewer = managedMember($ensemble, $role);
    $member = managedMember($ensemble, Role::Member);

    $this->actingAs($viewer)->get(route('ensembles.admin.members.show', [$ensemble, $member]))->assertStatus($status);
})->with([
    'admin' => [Role::Admin, 200],
    'moderator' => [Role::Moderator, 200],
    'member' => [Role::Member, 403],
    'guest' => [Role::Guest, 403],
]);

test('the member page is not found for someone outside the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);
    $outsider = managedMember(Ensemble::factory()->create(), Role::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.members.show', [$ensemble, $outsider]))->assertNotFound();
});

test('the invite page still opens', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = managedMember($ensemble, Role::Admin);

    $this->actingAs($admin)->get(route('ensembles.admin.members.invite', $ensemble))->assertOk();
});

// Inactive means no access to that ensemble

test('an inactive admin or moderator cannot open the admin section', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $user = managedMember($ensemble, $role);
    $ensemble->setMemberActive($user, false);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertForbidden();
    $this->actingAs($user)->get(route('ensembles.admin.members', $ensemble))->assertForbidden();
})->with([Role::Admin, Role::Moderator]);

test('an inactive admin cannot use the member actions', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $inactive = managedMember($ensemble, Role::Admin);
    $member = managedMember($ensemble, Role::Member);
    $ensemble->setMemberActive($inactive, false);

    membersPage($inactive, $ensemble)->call('removeMember', $member->id)->assertForbidden();

    expect(membershipOf($ensemble, $member))->not->toBeNull();
});

test('an inactive ensemble is left out of the sidebar and switcher', function () {
    $user = User::factory()->create();
    $kept = Ensemble::factory()->create(['name' => 'Kept Band']);
    $other = Ensemble::factory()->create(['name' => 'Other Band']);
    $left = Ensemble::factory()->create(['name' => 'Paused Band']);
    managedMember($left, Role::Admin);
    $kept->addMember($user, Role::Member);
    $other->addMember($user, Role::Member);
    $left->addMember($user, Role::Member);
    $left->setMemberActive($user, false);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Kept Band')
        ->assertSee('Other Band')
        ->assertDontSee('Paused Band');
});

test('a user cannot switch to an ensemble where they are inactive', function () {
    $user = User::factory()->create();
    $kept = Ensemble::factory()->create();
    $left = Ensemble::factory()->create();
    managedMember($left, Role::Admin);
    $kept->addMember($user, Role::Member);
    $left->addMember($user, Role::Member);
    $user->switchEnsemble($kept);
    $left->setMemberActive($user, false);

    $this->actingAs($user)->post(route('ensembles.switch', $left))->assertForbidden();

    expect($user->fresh()->active_ensemble_id)->toBe($kept->id);
});

test('making someone inactive moves them to their next active ensemble', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();
    managedMember($second, Role::Admin);
    $first->addMember($user, Role::Member);
    $second->addMember($user, Role::Member);
    $user->switchEnsemble($second);

    $second->setMemberActive($user, false);

    expect($user->fresh()->currentEnsemble()?->is($first))->toBeTrue();
});

test('someone inactive everywhere has no current ensemble and sees the create prompt', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Paused Band']);
    managedMember($ensemble, Role::Admin);
    $user = managedMember($ensemble, Role::Member);
    $user->switchEnsemble($ensemble);
    $ensemble->setMemberActive($user, false);

    expect($user->fresh()->currentEnsemble())->toBeNull();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Paused Band')
        ->assertSee('data-test="create-ensemble-link"', false);
});

test('reactivating restores access', function () {
    $ensemble = Ensemble::factory()->create();
    managedMember($ensemble, Role::Admin);
    $user = managedMember($ensemble, Role::Moderator);
    $ensemble->setMemberActive($user, false);
    $ensemble->setMemberActive($user, true);

    $this->actingAs($user)->get(route('ensembles.admin.index', $ensemble))->assertOk();
});
