<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function directorPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function directorMembership(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// Picking

test('a new ensemble has no Musical Director', function () {
    $ensemble = Ensemble::factory()->create();

    expect($ensemble->musicalDirector())->toBeNull()
        ->and($ensemble->musicalDirectorName())->toBeNull();
});

test('admins can pick a member as Musical Director', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = directorPerson($ensemble, Role::Admin);
    $director = directorPerson($ensemble, Role::Member, ['first_name' => 'Pat', 'last_name' => 'Baton']);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->assertSee('Musical Director')
        ->set('musical_director', (string) directorMembership($director, $ensemble)->id)
        ->call('save')
        ->assertHasNoErrors();

    $ensemble->refresh();

    expect($ensemble->musicalDirector()->is($director))->toBeTrue()
        ->and($ensemble->musical_director_name)->toBeNull()
        ->and($ensemble->musicalDirectorName())->toBe('Pat Baton');
});

test('admins can type the name of a Musical Director who is not on ensemblx', function () {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(directorPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->assertDontSee('data-test="musical-director-name"', false)
        ->set('musical_director', 'outside')
        ->assertSee('data-test="musical-director-name"', false)
        ->call('save')
        ->assertHasErrors(['musical_director_name' => 'required_if'])
        ->set('musical_director_name', '  Maestro Jones ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('musical_director', 'outside')
        ->assertSet('musical_director_name', 'Maestro Jones');

    $ensemble->refresh();

    expect($ensemble->musical_director_membership_id)->toBeNull()
        ->and($ensemble->musicalDirectorName())->toBe('Maestro Jones');
});

test('picking a member clears a typed name, and Nobody clears both', function () {
    $ensemble = Ensemble::factory()->create(['musical_director_name' => 'Maestro Jones']);
    $admin = directorPerson($ensemble, Role::Admin);
    $member = directorPerson($ensemble);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->assertSet('musical_director', 'outside')
        ->set('musical_director', (string) directorMembership($member, $ensemble)->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($ensemble->fresh()->musical_director_name)->toBeNull()
        ->and($ensemble->fresh()->musicalDirector()->is($member))->toBeTrue();

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->set('musical_director', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($ensemble->fresh())
        ->musical_director_membership_id->toBeNull()
        ->musical_director_name->toBeNull();
});

test('the Musical Director must be in this ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $outsider = directorPerson($other);

    Livewire::actingAs(directorPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('musical_director', (string) directorMembership($outsider, $other)->id)
        ->call('save')
        ->assertHasErrors(['musical_director' => 'exists']);
});

test('a typed name is 255 letters or fewer', function () {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(directorPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('musical_director', 'outside')
        ->set('musical_director_name', str_repeat('a', 256))
        ->call('save')
        ->assertHasErrors(['musical_director_name' => 'max']);
});

test('moderators cannot change the Musical Director', function () {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(directorPerson($ensemble, Role::Moderator))
        ->test('pages::ensemble.settings')
        ->set('musical_director', 'outside')
        ->set('musical_director_name', 'Maestro Jones')
        ->call('save')
        ->assertForbidden();

    expect($ensemble->fresh()->musical_director_name)->toBeNull();
});

test('moderators see the Musical Director on the read only settings', function () {
    $ensemble = Ensemble::factory()->create(['musical_director_name' => 'Maestro Jones']);

    $this->actingAs(directorPerson($ensemble, Role::Moderator))
        ->get(route('ensemble.settings'))
        ->assertOk()
        ->assertSeeInOrder(['Contact person', 'Musical Director', 'Maestro Jones']);
});

test('changing the Musical Director is written to the activity log', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = directorPerson($ensemble, Role::Admin);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->set('musical_director', 'outside')
        ->set('musical_director_name', 'Maestro Jones')
        ->call('save');

    $entry = Activity::where('log_name', 'ensembles')->where('event', 'updated')->sole();

    expect($entry->causer->is($admin))->toBeTrue()
        ->and($entry->properties['old'])->toBe(['musical_director_name' => null])
        ->and($entry->properties['attributes'])->toBe(['musical_director_name' => 'Maestro Jones']);
});

test('when the Musical Director leaves, nobody is filled in for them', function () {
    $ensemble = Ensemble::factory()->create();
    directorPerson($ensemble, Role::Admin);
    $director = directorPerson($ensemble);
    $ensemble->update(['musical_director_membership_id' => directorMembership($director, $ensemble)->id]);

    $ensemble->users()->detach($director);

    expect($ensemble->fresh()->musical_director_membership_id)->toBeNull()
        ->and($ensemble->fresh()->musicalDirectorName())->toBeNull();
});

// Showing it

test('the Members list shows a Musical Director pill beside a member who is the MD', function () {
    $ensemble = Ensemble::factory()->create();
    $director = directorPerson($ensemble, Role::Member, ['first_name' => 'Pat', 'last_name' => 'Baton']);
    $viewer = directorPerson($ensemble);
    $ensemble->update(['musical_director_membership_id' => directorMembership($director, $ensemble)->id]);

    $page = $this->actingAs($viewer)->get(route('ensemble.members'))->assertOk()->getContent();

    expect(substr_count($page, 'data-test="director-badge"'))->toBe(1);
    $this->actingAs($viewer)->get(route('ensemble.members'))->assertSeeInOrder(['Pat Baton', 'Musical Director']);
});

test('the Members list names a Musical Director who is not on ensemblx', function () {
    $ensemble = Ensemble::factory()->create(['musical_director_name' => 'Maestro Jones']);

    $this->actingAs(directorPerson($ensemble))
        ->get(route('ensemble.members'))
        ->assertSee('data-test="outside-director"', false)
        ->assertSee('Maestro Jones')
        ->assertDontSee('data-test="director-badge"', false);
});

test('with no Musical Director, the Members list shows no pill or line', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(directorPerson($ensemble))
        ->get(route('ensemble.members'))
        ->assertDontSee('data-test="outside-director"', false)
        ->assertDontSee('data-test="director-badge"', false);
});

test('the Musical Director profile card shows the pill, other profiles do not', function () {
    $ensemble = Ensemble::factory()->create();
    $director = directorPerson($ensemble);
    $other = directorPerson($ensemble);
    $ensemble->update(['musical_director_membership_id' => directorMembership($director, $ensemble)->id]);

    $this->actingAs($other)
        ->get(route('ensemble.members.show', directorMembership($director, $ensemble)->id))
        ->assertSee('data-test="director-badge"', false);

    $this->actingAs($director)
        ->get(route('ensemble.members.show', directorMembership($other, $ensemble)->id))
        ->assertDontSee('data-test="director-badge"', false);
});

test('super admins see the Musical Director on the ensemble page', function () {
    $ensemble = Ensemble::factory()->create(['musical_director_name' => 'Maestro Jones']);
    $super = User::factory()->create();
    $super->forceFill(['is_super_admin' => true])->save();

    $this->actingAs($super)
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertOk()
        ->assertSee('Maestro Jones');
});
