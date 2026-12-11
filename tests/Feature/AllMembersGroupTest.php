<?php

use App\Actions\CreateEnsemble;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Start an ensemble the way the app does, with an admin.
 */
function ensembleWithAllMembers(?User $admin = null): Ensemble
{
    return (new CreateEnsemble)->handle($admin ?? User::factory()->create(), [
        'ensemble_name' => 'Northside Concert Band',
        'ensemble_type' => 'concert_band',
        'town' => 'Brunswick',
    ], 'ensembles');
}

function allMembersOf(Ensemble $ensemble): Group
{
    return Group::where('ensemble_id', $ensemble->id)->where('is_all_members', true)->sole();
}

/**
 * @return array<int, int>
 */
function userIdsIn(Group $group): array
{
    return $group->memberships()->pluck('user_id')->sort()->values()->all();
}

test('a new ensemble gets an All Members group with its admin in it', function () {
    $admin = User::factory()->create();
    $ensemble = ensembleWithAllMembers($admin);

    $group = allMembersOf($ensemble);

    expect($group->name)->toBe('All Members')
        ->and($group->is_public)->toBeTrue()
        ->and(userIdsIn($group))->toBe([$admin->id]);
});

test('people who join are added automatically, except guests', function () {
    $ensemble = ensembleWithAllMembers();
    $admin = User::sole();

    $member = User::factory()->create();
    $moderator = User::factory()->create();
    $guest = User::factory()->create();
    $ensemble->users()->attach($member, ['role' => Role::Member]);
    $ensemble->users()->attach($moderator, ['role' => Role::Moderator]);
    $ensemble->users()->attach($guest, ['role' => Role::Guest]);

    expect(userIdsIn(allMembersOf($ensemble)))
        ->toBe(collect([$admin->id, $member->id, $moderator->id])->sort()->values()->all());
});

test('people who leave the ensemble leave the group', function () {
    $ensemble = ensembleWithAllMembers();
    $member = User::factory()->create();
    $ensemble->users()->attach($member, ['role' => Role::Member]);

    $ensemble->users()->detach($member);

    expect(userIdsIn(allMembersOf($ensemble)))->not->toContain($member->id);
});

test('changing someone to or from guest moves them out of or into the group', function () {
    $ensemble = ensembleWithAllMembers();
    $person = User::factory()->create();
    $ensemble->users()->attach($person, ['role' => Role::Member]);
    $membership = Membership::where('user_id', $person->id)->sole();

    $membership->update(['role' => Role::Guest]);
    expect(userIdsIn(allMembersOf($ensemble)))->not->toContain($person->id);

    $membership->update(['role' => Role::Member]);
    expect(userIdsIn(allMembersOf($ensemble)))->toContain($person->id);
});

test('joining another ensemble does not add someone to this one', function () {
    $first = ensembleWithAllMembers();
    $second = ensembleWithAllMembers();
    $person = User::factory()->create();
    $second->users()->attach($person, ['role' => Role::Member]);

    expect(userIdsIn(allMembersOf($first)))->not->toContain($person->id)
        ->and(userIdsIn(allMembersOf($second)))->toContain($person->id);
});

test('nobody can change, delete or hand pick people for All Members', function (Role $role) {
    $ensemble = ensembleWithAllMembers();
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);
    $user->switchEnsemble($ensemble);
    $group = allMembersOf($ensemble);
    $this->actingAs($user);

    $this->get(route('ensemble.groups.show', $group))
        ->assertOk()
        ->assertSee('This group looks after itself.')
        ->assertDontSee('data-test="edit-group-button"', false)
        ->assertDontSee('data-test="add-people"', false)
        ->assertDontSee('data-test="remove-person"', false);

    $this->get(route('ensemble.groups.edit', $group))->assertForbidden();

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->call('removePerson', Membership::where('user_id', $user->id)->sole()->id)
        ->assertForbidden();
})->with([Role::Admin, Role::Moderator]);

test('All Members comes first in the list, marked as automatic', function () {
    $ensemble = ensembleWithAllMembers();
    Group::factory()->for($ensemble)->create(['name' => 'Alto Saxes']);

    $this->actingAs(User::sole())
        ->get(route('ensemble.groups'))
        ->assertSeeInOrder(['All Members', 'Automatic', 'Alto Saxes']);
});

test('another group cannot be called All Members', function () {
    $ensemble = ensembleWithAllMembers();
    $this->actingAs(User::sole());

    Livewire::test('pages::ensemble.groups.create')
        ->set('name', 'All Members')
        ->call('create')
        ->assertHasErrors(['name' => 'unique']);
});

test('existing ensembles are given an All Members group when the app is updated', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $guest = User::factory()->create();
    $ensemble->users()->attach($admin, ['role' => Role::Admin]);
    $ensemble->users()->attach($member, ['role' => Role::Member]);
    $ensemble->users()->attach($guest, ['role' => Role::Guest]);
    $other = Ensemble::factory()->create();

    $migration = require database_path('migrations/2026_12_10_000003_add_all_members_groups.php');
    $migration->down();
    $migration->up();

    $group = allMembersOf($ensemble);
    expect($group->name)->toBe('All Members')
        ->and($group->is_public)->toBeTrue()
        ->and(userIdsIn($group))->toBe(collect([$admin->id, $member->id])->sort()->values()->all())
        ->and(allMembersOf($other)->memberships()->count())->toBe(0);
});
