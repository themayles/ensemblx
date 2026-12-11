<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function superAdminJoins(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

// Who gets in

test('the super admin section lives under /app', function () {
    $ensemble = Ensemble::factory()->create();

    expect(route('super-admin.home', absolute: false))->toBe('/app/super-admin')
        ->and(route('super-admin.ensembles', absolute: false))->toBe('/app/super-admin/ensembles')
        ->and(route('super-admin.ensembles.show', $ensemble, absolute: false))->toBe('/app/super-admin/ensembles/'.$ensemble->id);
});

test('nobody is super admin unless flagged', function () {
    expect(User::factory()->create()->fresh()->is_super_admin)->toBeFalse();
});

test('the super admin section opens on Ensembles', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.home'))
        ->assertRedirect('/app/super-admin/ensembles');
});

test('guests are sent to log in', function (string $route) {
    $ensemble = Ensemble::factory()->create();

    $this->get(route($route, $route === 'super-admin.ensembles.show' ? $ensemble : []))
        ->assertRedirect(route('login'));
})->with(['super-admin.ensembles', 'super-admin.ensembles.show']);

test('everyone else is turned away, even ensemble admins', function (string $route) {
    $ensemble = Ensemble::factory()->create();
    $admin = superAdminJoins($ensemble, Role::Admin);

    $this->actingAs($admin)
        ->get(route($route, $route === 'super-admin.ensembles.show' ? $ensemble : []))
        ->assertForbidden();
})->with(['super-admin.home', 'super-admin.ensembles', 'super-admin.ensembles.show']);

test('only the super admin sees the Super admin link in their name menu', function () {
    $ensemble = Ensemble::factory()->create();
    $member = superAdminJoins($ensemble, Role::Admin);
    $superAdmin = superAdminJoins($ensemble, Role::Member, ['is_super_admin' => true]);

    $this->actingAs($member)->get(route('dashboard'))
        ->assertDontSee('data-test="super-admin-link"', false);

    $this->actingAs($superAdmin)->get(route('dashboard'))
        ->assertSee('data-test="super-admin-link"', false)
        ->assertSee(route('super-admin.home'));
});

test('the super admin can get in without belonging to any ensemble', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertOk()
        ->assertSee('data-test="super-admin-layout"', false)
        ->assertSee('No ensembles yet.');
});

// Ensembles list

test('the super admin sees every ensemble, A to Z, with member counts', function () {
    $zebra = Ensemble::factory()->create(['name' => 'Zebra Big Band']);
    $alpha = Ensemble::factory()->create(['name' => 'Alpha Choir']);
    superAdminJoins($zebra);
    superAdminJoins($zebra);
    superAdminJoins($alpha);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertOk()
        ->assertSee('Ensembles (2)')
        ->assertSeeInOrder(['Alpha Choir', 'Zebra Big Band'])
        ->assertSee(route('super-admin.ensembles.show', $alpha))
        ->assertSee(route('super-admin.ensembles.show', $zebra));
});

test('the list has a link back to the app', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertSee('data-test="back-to-app"', false)
        ->assertSee(route('dashboard'));
});

// One ensemble

test('the super admin sees an ensemble\'s settings', function () {
    $ensemble = Ensemble::factory()->create([
        'name' => 'Bendigo Big Band',
        'short_name' => 'BBB',
        'town' => 'Bendigo',
        'email' => 'hello@bendigobigband.test',
        'rehearsal_address' => '12 View Street, Bendigo',
    ]);
    $contact = superAdminJoins($ensemble, Role::Admin, ['first_name' => 'Pat', 'last_name' => 'Nguyen']);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertOk()
        ->assertSee('Bendigo Big Band')
        ->assertSee('BBB')
        ->assertSee('Bendigo, VIC')
        ->assertSee('Australia/Melbourne')
        ->assertSee('Pat Nguyen')
        ->assertSee('hello@bendigobigband.test')
        ->assertSee('12 View Street, Bendigo');
});

test('the super admin sees every member with email and role', function () {
    $ensemble = Ensemble::factory()->create();
    superAdminJoins($ensemble, Role::Admin, ['first_name' => 'Zoe', 'last_name' => 'Smith', 'email' => 'zoe@example.test']);
    superAdminJoins($ensemble, Role::Guest, ['first_name' => 'Alex', 'last_name' => 'Jones', 'email' => 'alex@example.test']);
    superAdminJoins(Ensemble::factory()->create(), Role::Member, ['first_name' => 'Someone', 'last_name' => 'Elsewhere']);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertSee('Members (2)')
        ->assertSeeInOrder(['Alex Jones', 'alex@example.test', 'Guest', 'Zoe Smith', 'zoe@example.test', 'Admin'])
        ->assertDontSee('Someone Elsewhere');
});

test('the super admin sees every group, private ones too, and who is in them', function () {
    $ensemble = Ensemble::factory()->create();
    $sam = superAdminJoins($ensemble, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);
    superAdminJoins($ensemble, Role::Member, ['first_name' => 'Kim', 'last_name' => 'Wu']);

    $committee = Group::factory()->private()->create([
        'ensemble_id' => $ensemble->id,
        'name' => 'Committee',
        'description' => 'Runs the ensemble',
    ]);
    $committee->memberships()->attach(
        Membership::where('user_id', $sam->id)->where('ensemble_id', $ensemble->id)->sole()->id
    );
    Group::factory()->create(['ensemble_id' => $ensemble->id, 'name' => 'Saxophones']);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertSee('Groups (2)')
        ->assertSeeInOrder(['Committee', '[private]', 'Runs the ensemble', 'Sam Lee', 'Saxophones', '[public]', 'Nobody yet.']);
});

test('an ensemble with no groups says so', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles.show', $ensemble))
        ->assertSee('No groups yet.');
});

// Becoming super admin

test('the command makes the person with that email the super admin', function () {
    $user = User::factory()->create(['email' => 'richard@example.test']);

    $this->artisan('ensemblx:super-admin', ['email' => 'richard@example.test'])
        ->expectsOutputToContain('is now the super admin')
        ->assertSuccessful();

    expect($user->fresh()->is_super_admin)->toBeTrue();

    $entry = Activity::query()->where('log_name', 'super-admin')->sole();
    expect($entry->description)->toBe('Became super admin')
        ->and($entry->subject->is($user))->toBeTrue();
});

test('the command says so when nobody has that email', function () {
    $this->artisan('ensemblx:super-admin', ['email' => 'nobody@example.test'])
        ->expectsOutputToContain('Nobody has signed up with nobody@example.test.')
        ->assertFailed();
});

test('running the command twice changes nothing', function () {
    $user = User::factory()->superAdmin()->create(['email' => 'richard@example.test']);

    $this->artisan('ensemblx:super-admin', ['email' => 'richard@example.test'])
        ->expectsOutputToContain('already the super admin')
        ->assertSuccessful();

    expect(Activity::query()->where('log_name', 'super-admin')->count())->toBe(0);
});

test('the super admin flag cannot be filled in from a form', function () {
    $user = User::factory()->create();
    $user->fill(['is_super_admin' => true]);

    expect($user->is_super_admin)->not->toBeTrue();
});
