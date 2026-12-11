<?php

use App\Actions\CreateEnsemble;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

test('the activity tracker lives under /app/super-admin', function () {
    expect(route('super-admin.activity', absolute: false))->toBe('/app/super-admin/activity');
});

test('only the super admin can open the activity tracker', function () {
    $this->get(route('super-admin.activity'))->assertRedirect(route('login'));

    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->users()->attach($admin, ['role' => Role::Admin]);

    $this->actingAs($admin)->get(route('super-admin.activity'))->assertForbidden();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertOk()
        ->assertSee('data-test="super-admin-layout"', false);
});

test('the super admin section links to Activity', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertSee('data-test="super-admin-nav-activity"', false)
        ->assertSee(route('super-admin.activity'));
});

test('an empty tracker says so', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertSee('Nothing has happened yet.');
});

test('the tracker shows who did what, in which ensemble, newest first', function () {
    $user = User::factory()->create(['first_name' => 'Pat', 'last_name' => 'Nguyen']);

    (new CreateEnsemble)->handle($user, [
        'ensemble_name' => 'Bendigo Big Band',
        'ensemble_type' => Ensemble::factory()->make()->type->value,
        'town' => 'Bendigo',
    ], 'ensembles');

    $ensemble = Ensemble::query()->where('name', 'Bendigo Big Band')->sole();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertOk()
        ->assertSeeInOrder([
            'Started the All Members group',
            'Group: All Members',
            'Became admin of the ensemble',
            'Person: Pat Nguyen',
            'Created the ensemble',
        ])
        ->assertSee('Pat Nguyen')
        ->assertSee('Bendigo Big Band')
        ->assertSee(route('super-admin.ensembles.show', $ensemble))
        ->assertSee('[ensembles]', false);
});

test('the tracker shows the details saved with an entry', function () {
    $user = User::factory()->create();

    activity('ensembles')
        ->causedBy($user)
        ->withProperties(['old' => ['town' => 'Ballarat'], 'attributes' => ['town' => 'Bendigo']])
        ->log('Changed the ensemble settings');

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertSee('data-test="activity-details"', false)
        ->assertSee('Ballarat')
        ->assertSee('Bendigo');
});

test('entries nobody caused are shown as done by the app', function () {
    activity('groups')->log('Joined automatically');

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertSee('Joined automatically')
        ->assertSee('the app');
});

test('entries whose subject has gone still show', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Gone Band']);
    activity('ensembles')->performedOn($ensemble)->log('Created the ensemble');
    $ensemble->delete();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.activity'))
        ->assertOk()
        ->assertSee('Created the ensemble')
        ->assertDontSee('Gone Band');
});

test('the tracker shows 50 entries at a time', function () {
    foreach (range(1, 51) as $number) {
        activity('test')->log("Entry {$number}");
    }

    $superAdmin = User::factory()->superAdmin()->create();

    Livewire::actingAs($superAdmin)
        ->test('pages::super-admin.activity')
        ->assertSee('Entry 51')
        ->assertSee('Entry 2')
        ->assertDontSee('Entry 1 ')
        ->assertSeeHtml('data-test="older"')
        ->call('nextPage')
        ->assertSee('Entry 1')
        ->assertDontSee('Entry 51')
        ->assertSeeHtml('data-test="newer"');

    expect(Activity::count())->toBe(51);
});
