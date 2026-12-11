<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble and return them, logged in or not.
 */
function personIn(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function membershipFor(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function putInGroup(Group $group, User $user): void
{
    $group->memberships()->attach(membershipFor($user, $group->ensemble)->id);
}

// Where groups live

test('groups live under /app in the Ensemble section', function () {
    $group = Group::factory()->create();

    expect(route('ensemble.groups', absolute: false))->toBe('/app/ensemble/groups')
        ->and(route('ensemble.groups.create', absolute: false))->toBe('/app/ensemble/groups/create')
        ->and(route('ensemble.groups.show', $group, false))->toBe('/app/ensemble/groups/'.$group->id)
        ->and(route('ensemble.groups.edit', $group, false))->toBe('/app/ensemble/groups/'.$group->id.'/edit');
});

test('the Ensemble section has a Groups tab', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(personIn($ensemble))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Members', 'Groups'])
        ->assertSee(route('ensemble.groups'));
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensemble.groups'))->assertRedirect(route('login'));
});

// Seeing groups

test('a friendly empty state shows when there are no groups', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(personIn($ensemble))
        ->get(route('ensemble.groups'))
        ->assertOk()
        ->assertSee('No groups yet.')
        ->assertDontSee('data-test="new-group-button"', false);

    $this->actingAs(personIn($ensemble, Role::Admin))
        ->get(route('ensemble.groups'))
        ->assertSee('Start one to get going.')
        ->assertSee('data-test="new-group-button"', false);
});

test('everyone sees public groups A to Z with how many people are in them', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = personIn($ensemble, Role::Guest);

    $trumpets = Group::factory()->for($ensemble)->create(['name' => 'Trumpets', 'description' => 'Everyone on trumpet']);
    Group::factory()->for($ensemble)->create(['name' => 'Clarinets']);
    putInGroup($trumpets, personIn($ensemble));
    putInGroup($trumpets, personIn($ensemble));

    $this->actingAs($viewer)
        ->get(route('ensemble.groups'))
        ->assertOk()
        ->assertSeeInOrder(['Clarinets', 'Nobody yet', 'Trumpets', 'Everyone on trumpet', '2 people']);
});

test('private groups are seen only by admins, moderators and the people in them', function () {
    $ensemble = Ensemble::factory()->create();
    $committee = Group::factory()->for($ensemble)->private()->create(['name' => 'Committee']);

    $inside = personIn($ensemble);
    putInGroup($committee, $inside);

    foreach ([personIn($ensemble, Role::Admin), personIn($ensemble, Role::Moderator), $inside] as $user) {
        $this->actingAs($user)->get(route('ensemble.groups'))->assertSee('Committee')->assertSee('Private');
        $this->actingAs($user)->get(route('ensemble.groups.show', $committee))->assertOk()->assertSee('Committee');
    }

    foreach ([personIn($ensemble), personIn($ensemble, Role::Guest)] as $user) {
        $this->actingAs($user)->get(route('ensemble.groups'))->assertDontSee('Committee');
        $this->actingAs($user)->get(route('ensemble.groups.show', $committee))->assertNotFound();
    }
});

test('groups from other ensembles are never shown or opened', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = personIn($ensemble, Role::Admin);
    $elsewhere = Group::factory()->create(['name' => 'Someone Elses Saxes']);

    $this->actingAs($viewer)->get(route('ensemble.groups'))->assertDontSee('Someone Elses Saxes');
    $this->actingAs($viewer)->get(route('ensemble.groups.show', $elsewhere))->assertNotFound();
    $this->actingAs($viewer)->get(route('ensemble.groups.edit', $elsewhere))->assertNotFound();
});

test('a group only opens while its ensemble is the one being looked at', function () {
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();
    $user = personIn($first, Role::Admin);
    $second->users()->attach($user, ['role' => Role::Admin]);
    $group = Group::factory()->for($first)->create();

    $user->switchEnsemble($first);
    $this->actingAs($user)->get(route('ensemble.groups.show', $group))->assertOk();

    $user->switchEnsemble($second);
    $this->actingAs($user)->get(route('ensemble.groups.show', $group))->assertNotFound();
});

test('a group page lists its people A to Z with what it is for', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create(['name' => 'Saxophones', 'description' => 'Altos, tenors and the bari']);
    putInGroup($group, personIn($ensemble, attributes: ['first_name' => 'Zara', 'last_name' => 'Ng']));
    putInGroup($group, personIn($ensemble, attributes: ['first_name' => 'Ben', 'last_name' => 'Ward']));
    personIn($ensemble, attributes: ['first_name' => 'Not', 'last_name' => 'Included']);

    $this->actingAs(personIn($ensemble))
        ->get(route('ensemble.groups.show', $group))
        ->assertOk()
        ->assertSeeInOrder(['Saxophones', 'Altos, tenors and the bari', 'Ben Ward', 'Zara Ng'])
        ->assertDontSee('Not Included')
        ->assertDontSee('data-test="add-people"', false)
        ->assertDontSee('data-test="remove-person"', false)
        ->assertDontSee('data-test="edit-group-button"', false);
});

// Starting a group

test('admins and moderators can start a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $user = personIn($ensemble, $role);
    $this->actingAs($user);

    $this->get(route('ensemble.groups.create'))->assertOk()->assertSee('Start a group');

    Livewire::test('pages::ensemble.groups.create')
        ->set('name', 'Low Brass')
        ->set('description', 'Trombones, euphs and tubas')
        ->set('is_public', false)
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensemble.groups.show', Group::sole()));

    $group = Group::sole();
    expect($group->ensemble_id)->toBe($ensemble->id)
        ->and($group->name)->toBe('Low Brass')
        ->and($group->description)->toBe('Trombones, euphs and tubas')
        ->and($group->is_public)->toBeFalse();

    $activity = Activity::where('log_name', 'groups')->sole();
    expect($activity->event)->toBe('created')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->subject_id)->toBe($group->id);
})->with([Role::Admin, Role::Moderator]);

test('a new group is public unless you untick it and has no description unless you give one', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(personIn($ensemble, Role::Admin));

    Livewire::test('pages::ensemble.groups.create')
        ->assertSet('is_public', true)
        ->set('name', 'Flutes')
        ->call('create')
        ->assertHasNoErrors();

    $group = Group::sole();
    expect($group->is_public)->toBeTrue()
        ->and($group->description)->toBeNull();
});

test('members and guests cannot start a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(personIn($ensemble, $role));

    $this->get(route('ensemble.groups.create'))->assertForbidden();

    expect(Group::count())->toBe(0);
})->with([Role::Member, Role::Guest]);

test('a group needs a name that is not already used in the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    Group::factory()->for($ensemble)->create(['name' => 'Trumpets']);
    Group::factory()->create(['name' => 'Clarinets']);
    $this->actingAs(personIn($ensemble, Role::Admin));

    Livewire::test('pages::ensemble.groups.create')
        ->set('name', '')
        ->call('create')
        ->assertHasErrors(['name' => 'required']);

    Livewire::test('pages::ensemble.groups.create')
        ->set('name', 'Trumpets')
        ->call('create')
        ->assertHasErrors(['name' => 'unique']);

    Livewire::test('pages::ensemble.groups.create')
        ->set('name', 'Clarinets')
        ->call('create')
        ->assertHasNoErrors();
});

// Changing and deleting a group

test('admins and moderators can change a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create(['name' => 'Saxes', 'is_public' => true]);
    $this->actingAs(personIn($ensemble, $role));

    $this->get(route('ensemble.groups.edit', $group))->assertOk()->assertSee('Change group details');

    Livewire::test('pages::ensemble.groups.edit', ['group' => $group])
        ->assertSet('name', 'Saxes')
        ->set('name', 'Saxophones')
        ->set('description', 'All the saxes')
        ->set('is_public', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensemble.groups.show', $group));

    $group->refresh();
    expect($group->name)->toBe('Saxophones')
        ->and($group->description)->toBe('All the saxes')
        ->and($group->is_public)->toBeFalse();

    $activity = Activity::where('log_name', 'groups')->where('event', 'updated')->sole();
    expect($activity->properties['old']['name'])->toBe('Saxes')
        ->and($activity->properties['attributes']['name'])->toBe('Saxophones');
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot change a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $this->actingAs(personIn($ensemble, $role));

    $this->get(route('ensemble.groups.edit', $group))->assertForbidden();
})->with([Role::Member, Role::Guest]);

test('only admins can delete a group, and its people stay in the ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create(['name' => 'Percussion']);
    $player = personIn($ensemble);
    putInGroup($group, $player);

    $this->actingAs(personIn($ensemble, Role::Moderator));
    $this->get(route('ensemble.groups.edit', $group))->assertDontSee('data-test="delete-group-button"', false);
    Livewire::test('pages::ensemble.groups.edit', ['group' => $group])->call('delete')->assertForbidden();
    expect(Group::count())->toBe(1);

    $this->actingAs(personIn($ensemble, Role::Admin));
    $this->get(route('ensemble.groups.edit', $group))->assertSee('data-test="delete-group-button"', false);
    Livewire::test('pages::ensemble.groups.edit', ['group' => $group])
        ->call('delete')
        ->assertRedirect(route('ensemble.groups'));

    expect(Group::count())->toBe(0)
        ->and(membershipFor($player, $ensemble)->exists)->toBeTrue()
        ->and(Activity::where('log_name', 'groups')->where('event', 'deleted')->count())->toBe(1);
});

// Who is in a group

test('admins and moderators can add people from the ensemble to a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $alex = personIn($ensemble, attributes: ['first_name' => 'Alex', 'last_name' => 'Kelly']);
    $sam = personIn($ensemble, Role::Guest, ['first_name' => 'Sam', 'last_name' => 'Ross']);
    $this->actingAs(personIn($ensemble, $role));

    $this->get(route('ensemble.groups.show', $group))
        ->assertSee('Nobody in here yet.')
        ->assertSee('data-test="add-people"', false)
        ->assertSeeInOrder(['Add people', 'Alex Kelly', 'Sam Ross']);

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->set('selected', [(string) membershipFor($alex, $ensemble)->id, (string) membershipFor($sam, $ensemble)->id])
        ->call('addPeople')
        ->assertHasNoErrors()
        ->assertSet('selected', []);

    expect($group->memberships()->pluck('ensemble_user.id')->sort()->values()->all())
        ->toBe(collect([membershipFor($alex, $ensemble)->id, membershipFor($sam, $ensemble)->id])->sort()->values()->all())
        ->and(Activity::where('log_name', 'groups')->where('event', 'member-added')->count())->toBe(2);
})->with([Role::Admin, Role::Moderator]);

test('adding asks for at least one ticked person', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $this->actingAs(personIn($ensemble, Role::Admin));

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->call('addPeople')
        ->assertHasErrors('selected');
});

test('people from another ensemble can never be added', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $other = Ensemble::factory()->create();
    $stranger = personIn($other);
    $this->actingAs(personIn($ensemble, Role::Admin));

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->set('selected', [(string) membershipFor($stranger, $other)->id])
        ->call('addPeople');

    expect($group->memberships()->count())->toBe(0);
});

test('a person can be in many groups', function () {
    $ensemble = Ensemble::factory()->create();
    $player = personIn($ensemble);
    $saxes = Group::factory()->for($ensemble)->create(['name' => 'Saxophones']);
    $committee = Group::factory()->for($ensemble)->create(['name' => 'Committee']);
    $this->actingAs(personIn($ensemble, Role::Admin));

    foreach ([$saxes, $committee] as $group) {
        Livewire::test('pages::ensemble.groups.show', ['group' => $group])
            ->set('selected', [(string) membershipFor($player, $ensemble)->id])
            ->call('addPeople');
    }

    expect(membershipFor($player, $ensemble)->groups()->pluck('name')->sort()->values()->all())
        ->toBe(['Committee', 'Saxophones']);
});

test('admins and moderators can take people out of a group', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $player = personIn($ensemble);
    putInGroup($group, $player);
    $this->actingAs(personIn($ensemble, $role));

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->call('removePerson', membershipFor($player, $ensemble)->id)
        ->assertHasNoErrors();

    expect($group->memberships()->count())->toBe(0)
        ->and(Activity::where('log_name', 'groups')->where('event', 'member-removed')->count())->toBe(1);
})->with([Role::Admin, Role::Moderator]);

test('members cannot add or take out people', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $inside = personIn($ensemble);
    putInGroup($group, $inside);
    $outside = personIn($ensemble);
    $this->actingAs(personIn($ensemble));

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->set('selected', [(string) membershipFor($outside, $ensemble)->id])
        ->call('addPeople')
        ->assertForbidden();

    Livewire::test('pages::ensemble.groups.show', ['group' => $group])
        ->call('removePerson', membershipFor($inside, $ensemble)->id)
        ->assertForbidden();

    expect($group->memberships()->count())->toBe(1);
});

test('leaving the ensemble takes a person out of its groups', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $player = personIn($ensemble);
    putInGroup($group, $player);

    $ensemble->users()->detach($player);

    expect($group->memberships()->count())->toBe(0);
});

test('a group page has a Remove button and a small link to start another group for admins and moderators', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();
    $viewer = personIn($ensemble, $role);
    putInGroup($group, personIn($ensemble));

    $this->actingAs($viewer)
        ->get(route('ensemble.groups.show', $group))
        ->assertSee('Remove')
        ->assertDontSee('Take out')
        ->assertSee('data-test="start-another-group"', false)
        ->assertSee(route('ensemble.groups.create'));
})->with([Role::Admin, Role::Moderator]);

test('members do not see the link to start a group on a group page', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create();

    $this->actingAs(personIn($ensemble))
        ->get(route('ensemble.groups.show', $group))
        ->assertDontSee('data-test="start-another-group"', false);
});

test('groups the viewer is in show a You\'re in this group pill', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = personIn($ensemble);
    $mine = Group::factory()->for($ensemble)->create(['name' => 'Saxophones']);
    Group::factory()->for($ensemble)->create(['name' => 'Trumpets']);
    putInGroup($mine, $viewer);

    $this->actingAs($viewer)
        ->get(route('ensemble.groups'))
        ->assertSeeInOrder(['Saxophones', 'You&#039;re in this group', 'Trumpets'], false)
        ->assertSee('data-test="you-are-in"', false);

    expect(substr_count($this->get(route('ensemble.groups'))->getContent(), 'data-test="you-are-in"'))->toBe(1);
});
