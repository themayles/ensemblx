<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function joinEnsemble(User $user, Ensemble $ensemble, Role $role = Role::Member): void
{
    $ensemble->users()->attach($user, ['role' => $role]);
}

test('the Ensemble section lives under /app', function () {
    expect(route('ensemble', absolute: false))->toBe('/app/ensemble')
        ->and(route('ensemble.members', absolute: false))->toBe('/app/ensemble/members');
});

test('the Ensemble section opens on its Overview', function () {
    $user = User::factory()->create();
    joinEnsemble($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('ensemble'))
        ->assertRedirect('/app/ensemble/overview');
});

test('the top bar links to Home and Ensemble, between the logo and your menu', function () {
    $user = User::factory()->create();
    joinEnsemble($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('data-test="main-nav"', false)
        ->assertSeeInOrder([
            '<header',
            'data-test="home-link"',
            'data-test="main-nav"',
            'data-test="nav-dashboard"',
            'data-test="nav-ensemble"',
            'data-test="account-menu-button"',
            '</header>',
        ], false)
        ->assertSee(route('ensemble'));
});

test('the navigation bar shows on every logged in page', function (string $route) {
    $user = User::factory()->create();
    joinEnsemble($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route($route))
        ->assertOk()
        ->assertSee('data-test="nav-dashboard"', false)
        ->assertSee('data-test="nav-ensemble"', false);
})->with(['dashboard', 'ensemble.members', 'profile.edit', 'appearance.edit', 'ensembles.create']);

test('the navigation bar marks the section you are in', function () {
    $user = User::factory()->create();
    joinEnsemble($user, Ensemble::factory()->create());

    $navLink = function (string $html, string $name): string {
        preg_match('/<a\b[^>]*data-test="nav-'.$name.'"[^>]*>/s', $html, $match);

        return $match[0] ?? '';
    };

    $page = $this->actingAs($user)->get(route('ensemble.members'))->getContent();
    expect($navLink($page, 'ensemble'))->toContain('aria-current="page"')
        ->and($navLink($page, 'dashboard'))->not->toContain('aria-current');

    $page = $this->actingAs($user)->get(route('dashboard'))->getContent();
    expect($navLink($page, 'dashboard'))->toContain('aria-current="page"')
        ->and($navLink($page, 'ensemble'))->not->toContain('aria-current');
});

test('someone in no ensemble gets no Ensemble link and is sent home', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('data-test="nav-dashboard"', false)
        ->assertDontSee('data-test="nav-ensemble"', false);

    $this->actingAs($user)
        ->get(route('ensemble.members'))
        ->assertRedirect(route('dashboard'));
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensemble.members'))->assertRedirect(route('login'));
});

test('people who have not confirmed their email are asked to', function () {
    $user = User::factory()->unverified()->create();
    joinEnsemble($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('ensemble.members'))
        ->assertRedirect(route('verification.notice'));
});

test('everyone in the ensemble sees every member with their role, A to Z', function (Role $viewerRole) {
    $ensemble = Ensemble::factory()->create(['name' => 'Northside Concert Band']);

    $viewer = User::factory()->create(['first_name' => 'Morgan', 'last_name' => 'Lee']);
    joinEnsemble($viewer, $ensemble, $viewerRole);

    joinEnsemble(User::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Brown']), $ensemble, Role::Admin);
    joinEnsemble(User::factory()->create(['first_name' => 'Alex', 'last_name' => 'Nguyen']), $ensemble, Role::Moderator);
    joinEnsemble(User::factory()->create(['first_name' => 'Alex', 'last_name' => 'Kelly']), $ensemble, Role::Guest);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertOk()
        ->assertSee('Northside Concert Band')
        ->assertSeeInOrder(['data-test="section-heading"', 'Members'], false)
        ->assertSeeInOrder([
            'Alex Kelly', 'Guest',
            'Alex Nguyen', 'Moderator',
            'Morgan Lee', $viewerRole->label(),
            'Zoe Brown', 'Admin',
        ]);
})->with([Role::Admin, Role::Moderator, Role::Member, Role::Guest]);

test('the list shows names and roles only, never contact details', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    joinEnsemble($viewer, $ensemble);

    $other = User::factory()->create(['email' => 'private.person@example.com']);
    joinEnsemble($other, $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertSee($other->name)
        ->assertDontSee('private.person@example.com');
});

test('the list only shows the ensemble the person is looking at', function () {
    $viewer = User::factory()->create();

    $first = Ensemble::factory()->create(['name' => 'Bayside Big Band']);
    joinEnsemble($viewer, $first);
    joinEnsemble(User::factory()->create(['first_name' => 'Bayside', 'last_name' => 'Player']), $first);

    $second = Ensemble::factory()->create(['name' => 'Coburg Community Choir']);
    joinEnsemble($viewer, $second);
    joinEnsemble(User::factory()->create(['first_name' => 'Coburg', 'last_name' => 'Singer']), $second);

    $viewer->switchEnsemble($first);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertSee('Bayside Player')
        ->assertDontSee('Coburg Singer');

    $viewer->switchEnsemble($second);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertSee('Coburg Singer')
        ->assertDontSee('Bayside Player');
});

test('people from other ensembles are never listed', function () {
    $viewer = User::factory()->create();
    joinEnsemble($viewer, Ensemble::factory()->create());

    $stranger = User::factory()->create(['first_name' => 'Total', 'last_name' => 'Stranger']);
    joinEnsemble($stranger, Ensemble::factory()->create());

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertDontSee('Total Stranger');
});

test('the contact person has a contact pill on the Members list', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'First']);
    $picked = User::factory()->create(['first_name' => 'Bo', 'last_name' => 'Picked']);
    joinEnsemble($admin, $ensemble, Role::Admin);
    joinEnsemble($picked, $ensemble);
    $pill = ucfirst($ensemble->word()).' contact';

    // Nobody picked: the longest standing admin is the contact.
    $this->actingAs($picked)
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Ada First', $pill, 'Admin', 'Bo Picked']);

    $ensemble->update(['contact_membership_id' => $ensemble->users()->whereKey($picked->id)->first()->membership->id]);

    $this->get(route('ensemble.members'))
        ->assertSeeInOrder(['Ada First', 'Admin', 'Bo Picked', $pill, 'Member']);
});
