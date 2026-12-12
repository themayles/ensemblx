<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a person in an ensemble and return their membership.
 */
function profileMembership(User $user, Ensemble $ensemble, Role $role = Role::Member, array $profile = []): Membership
{
    $ensemble->users()->attach($user, ['role' => $role, ...$profile]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// Where things live

test('profile pages live under /app', function () {
    expect(route('member-profile', absolute: false))->toBe('/app/profile')
        ->and(route('member-profile.edit', absolute: false))->toBe('/app/profile/edit')
        ->and(route('ensemble.members.show', 5, absolute: false))->toBe('/app/ensemble/members/5');
});

test('Profile sits in the main navigation between Home and the ensemble', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSeeInOrder([
            'data-test="main-nav"',
            'data-test="nav-dashboard"',
            'data-test="nav-member-profile"',
            'data-test="nav-ensemble"',
        ], false)
        ->assertSee(route('member-profile'));
});

test('Profile is no longer in the name menu, Settings still is', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create());

    $page = $this->actingAs($user)->get(route('dashboard'))->getContent();

    // The name menu runs from its button to the Log out button at its foot.
    $menu = str($page)->after('data-test="account-menu-button"')->before('data-test="logout-button"')->toString();

    expect($menu)->not->toContain(route('member-profile'))
        ->and($menu)->toContain(route('profile.edit'));
});

test('someone in no ensemble has no Profile link', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertDontSee('data-test="nav-member-profile"', false);
});

test('Profile is marked current on your own profile, Ensemble on someone else\'s', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();
    $mine = profileMembership($user, $ensemble);
    $theirs = profileMembership(User::factory()->create(), $ensemble);

    $currentPill = function (string $html): ?string {
        preg_match('/<a\b[^>]*aria-current="page"[^>]*data-test="(nav-[a-z-]+)"/s', $html, $match);

        return $match[1] ?? null;
    };

    $this->actingAs($user);

    expect($currentPill($this->get(route('ensemble.members.show', $mine))->getContent()))->toBe('nav-member-profile')
        ->and($currentPill($this->get(route('member-profile.edit'))->getContent()))->toBe('nav-member-profile')
        ->and($currentPill($this->get(route('ensemble.members.show', $theirs))->getContent()))->toBe('nav-ensemble');
});

test('Profile opens your profile in the ensemble you are looking at', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();
    profileMembership($user, $first);
    $secondMembership = profileMembership($user, $second);
    $user->forceFill(['current_ensemble_id' => $second->id])->save();

    $this->actingAs($user)
        ->get(route('member-profile'))
        ->assertRedirect(route('ensemble.members.show', $secondMembership));
});

test('Profile sends someone in no ensemble home', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('member-profile'))
        ->assertRedirect(route('dashboard'));
});

// Looking at profiles

test('names on the Members page link to their profiles', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    profileMembership($viewer, $ensemble);
    $other = profileMembership(User::factory()->create(), $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertSee(route('ensemble.members.show', $other));
});

test('everyone in the ensemble can see a profile, phone included', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $owner = User::factory()->create(['first_name' => 'Kylie', 'last_name' => 'Nguyen']);
    $membership = profileMembership($owner, $ensemble, Role::Member, [
        'phone' => '0412 345 678',
        'town' => 'Bendigo',
        'fun_fact' => 'I once played for the Queen.',
    ]);
    $viewer = User::factory()->create();
    profileMembership($viewer, $ensemble, $role);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $membership))
        ->assertOk()
        ->assertSee('Kylie Nguyen')
        ->assertSee('0412 345 678')
        ->assertSee('tel:0412345678', false)
        ->assertSee('Bendigo')
        ->assertSee('I once played for the Queen.')
        ->assertDontSee('data-test="edit-profile-button"', false);
})->with([Role::Admin, Role::Moderator, Role::Member, Role::Guest]);

test('a blank field is left off the profile', function () {
    $ensemble = Ensemble::factory()->create();
    $membership = profileMembership(User::factory()->create(), $ensemble, Role::Member, ['town' => 'Ballarat']);
    $viewer = User::factory()->create();
    profileMembership($viewer, $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $membership))
        ->assertSee('Ballarat')
        ->assertDontSee('tel:', false)
        ->assertDontSee('fun fact', false);
});

test('an empty profile says so in a friendly way', function () {
    $ensemble = Ensemble::factory()->create();
    $membership = profileMembership(User::factory()->create(['first_name' => 'Kylie']), $ensemble);
    $viewer = User::factory()->create();
    profileMembership($viewer, $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $membership))
        ->assertSee('Kylie hasn&#039;t added much yet.', false);
});

test('the profile shows the person\'s own details for that ensemble only', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $elsewhere = Ensemble::factory()->create();
    $membership = profileMembership($user, $here, Role::Member, ['town' => 'Bendigo']);
    profileMembership($user, $elsewhere, Role::Member, ['town' => 'Geelong']);
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $membership))
        ->assertSee('Bendigo')
        ->assertDontSee('Geelong');
});

test('the owner sees an Edit button on their own profile', function () {
    $user = User::factory()->create();
    $membership = profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $membership))
        ->assertSee('data-test="edit-profile-button"', false)
        ->assertSee(route('member-profile.edit'));
});

test('you cannot see the profile of someone in another ensemble', function () {
    $viewer = User::factory()->create();
    profileMembership($viewer, Ensemble::factory()->create());
    $stranger = profileMembership(User::factory()->create(), Ensemble::factory()->create());

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $stranger))
        ->assertNotFound();
});

test('you must be logged in to see a profile', function () {
    $membership = profileMembership(User::factory()->create(), Ensemble::factory()->create());

    $this->get(route('ensemble.members.show', $membership))->assertRedirect(route('login'));
});

// Editing

test('you can save your profile for the ensemble you are looking at', function () {
    $user = User::factory()->create();
    $membership = profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('phone', ' 0412 345 678 ')
        ->set('town', 'Castlemaine')
        ->set('fun_fact', 'I play the spoons.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensemble.members.show', $membership));

    expect($membership->fresh())
        ->phone->toBe('0412 345 678')
        ->town->toBe('Castlemaine')
        ->fun_fact->toBe('I play the spoons.');
});

test('the form starts with what you saved before', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Kyneton']);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->assertSet('town', 'Kyneton');
});

test('clearing a field removes it', function () {
    $user = User::factory()->create();
    $membership = profileMembership($user, Ensemble::factory()->create(), Role::Member, ['phone' => '0412 345 678']);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('phone', '')->call('save')->assertHasNoErrors();

    expect($membership->fresh()->phone)->toBeNull();
});

test('saving changes only this ensemble when the box is not ticked', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = profileMembership($user, $here);
    $other = profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Geelong']);
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('town', 'Bendigo')->call('save');

    expect($membership->fresh()->town)->toBe('Bendigo')
        ->and($other->fresh()->town)->toBe('Geelong');
});

test('ticking For all ensemblx memberships copies the profile to every ensemble', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = profileMembership($user, $here);
    $second = profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Geelong', 'fun_fact' => 'Old fact']);
    $third = profileMembership($user, Ensemble::factory()->create(), Role::Guest);
    $someoneElse = profileMembership(User::factory()->create(), $here, Role::Member, ['town' => 'Ballarat']);
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('phone', '0412 345 678')
        ->set('town', 'Bendigo')
        ->set('fun_fact', '')
        ->set('everywhere', true)
        ->call('save')
        ->assertHasNoErrors();

    foreach ([$membership, $second, $third] as $each) {
        expect($each->fresh())
            ->phone->toBe('0412 345 678')
            ->town->toBe('Bendigo')
            ->fun_fact->toBeNull();
    }

    expect($someoneElse->fresh()->town)->toBe('Ballarat');
});

test('a copied profile is not linked: changing one later leaves the others alone', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = profileMembership($user, $here);
    $other = profileMembership($user, Ensemble::factory()->create());
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('town', 'Bendigo')->set('everywhere', true)->call('save');
    Livewire::test('pages::profile.edit')->set('town', 'Echuca')->call('save');

    expect($membership->fresh()->town)->toBe('Echuca')
        ->and($other->fresh()->town)->toBe('Bendigo');
});

test('the For all box only shows to someone in more than one ensemble', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('member-profile.edit'))
        ->assertOk()
        ->assertDontSee('data-test="everywhere-checkbox"', false);

    profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('member-profile.edit'))
        ->assertSee('data-test="everywhere-checkbox"', false)
        ->assertSee('For all ensemblx memberships');
});

test('the profile fields are checked', function (string $field, string $value) {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);
})->with([
    'phone with letters' => ['phone', 'call me maybe'],
    'phone too short' => ['phone', '12345'],
    'phone too long' => ['phone', str_repeat('1', 31)],
    'town too long' => ['town', str_repeat('a', 101)],
    'fun fact too long' => ['fun_fact', str_repeat('a', 281)],
]);

test('a fun fact of 280 characters is fine', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('fun_fact', str_repeat('a', 280))
        ->call('save')
        ->assertHasNoErrors();
});

test('someone in no ensemble is sent home from the edit page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::profile.edit')->assertRedirect(route('dashboard'));
});

// Audit trail

test('a profile change is written to the activity log', function () {
    $user = User::factory()->create();
    $membership = profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Geelong']);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('town', 'Bendigo')->call('save');

    $activity = Activity::where('log_name', 'profiles')->sole();

    expect($activity->causer->is($user))->toBeTrue()
        ->and($activity->subject->is($membership))->toBeTrue()
        ->and($activity->event)->toBe('updated')
        ->and($activity->properties['old'])->toBe(['town' => 'Geelong'])
        ->and($activity->properties['attributes'])->toBe(['town' => 'Bendigo']);
});

test('copying to all logs one entry for each profile that changed', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    profileMembership($user, $here);
    profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Bendigo']);
    profileMembership($user, Ensemble::factory()->create());
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('town', 'Bendigo')->set('everywhere', true)->call('save');

    expect(Activity::where('log_name', 'profiles')->count())->toBe(2);
});

test('saving without changes logs nothing', function () {
    $user = User::factory()->create();
    profileMembership($user, Ensemble::factory()->create(), Role::Member, ['town' => 'Bendigo']);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->call('save');

    expect(Activity::where('log_name', 'profiles')->count())->toBe(0);
});

test('your own profile heading says it is your profile in this ensemble only', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);
    $user = User::factory()->create(['first_name' => 'Kylie', 'last_name' => 'Nguyen']);
    $mine = profileMembership($user, $ensemble);
    $theirs = profileMembership(User::factory()->create(['first_name' => 'Sam', 'last_name' => 'Lee']), $ensemble);

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $mine))
        ->assertSee('Your '.$ensemble->word().' profile')
        ->assertSee('This is how other members of Bendigo Big Band see you.')
        ->assertDontSee('can be different');

    $this->get(route('member-profile.edit'))
        ->assertSee('Edit your '.$ensemble->word().' profile')
        ->assertSee('This is how other members of Bendigo Big Band will see you.')
        ->assertDontSee('can be different');

    $this->get(route('ensemble.members.show', $theirs))
        ->assertSee('Sam Lee')
        ->assertDontSee('Your '.$ensemble->word().' profile');
});

test('the note mentions other profiles only to someone in more than one ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();
    $mine = profileMembership($user, $ensemble);
    profileMembership($user, Ensemble::factory()->create());
    $user->forceFill(['current_ensemble_id' => $ensemble->id])->save();

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $mine))
        ->assertSee('Your profile in any other '.$ensemble->word().' can be different.');

    $this->get(route('member-profile.edit'))
        ->assertSee('Your profile in any other '.$ensemble->word().' can be different.');
});

test('a small link under the profile goes back to the members list', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    profileMembership($viewer, $ensemble);
    $membership = profileMembership(User::factory()->create(), $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $membership))
        ->assertSeeInOrder(['data-test="profile-card"', 'data-test="back-to-members"'], false)
        ->assertSee('Back to the members list.')
        ->assertSee(route('ensemble.members'));
});
