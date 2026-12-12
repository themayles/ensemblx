<?php

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function startEnsemble(array $overrides = [])
{
    $values = [
        'ensemble_name' => 'Bendigo Big Band',
        'ensemble_type' => 'big_band',
        'town' => 'Bendigo',
        ...$overrides,
    ];

    $component = Livewire::test('pages::ensembles.create');

    foreach ($values as $field => $value) {
        $component->set($field, $value);
    }

    return $component->call('create');
}

test('the home screen invites people to start another ensemble', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertSeeInOrder([
            'Events will show here',
            'Loving ensemblx?',
            'Try it with another ensemble you belong to.',
        ])
        ->assertDontSee('border-dashed', false)
        ->assertSee(route('ensembles.create'));
});

test('the page lives under /app', function () {
    expect(route('ensembles.create', absolute: false))->toBe('/app/ensembles/create');
});

test('the page can be shown to anyone logged in', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertOk()
        ->assertSeeInOrder([
            'Start another ensemble',
            'Ensemble name',
            'What kind of ensemble is it?',
            'Town',
            'Create my ensemble',
        ]);
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensembles.create'))->assertRedirect(route('login'));
});

test('people who have not confirmed their email cannot start an ensemble', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('ensembles.create'))
        ->assertRedirect(route('verification.notice'));
});

test('the page offers every type of ensemble in order', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensembles.create'))
        ->assertSeeInOrder(array_map(fn (EnsembleType $type) => $type->label(), EnsembleType::cases()));
});

test('starting an ensemble makes the person its admin and takes them home', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    startEnsemble()
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $ensemble = Ensemble::sole();
    expect($ensemble->name)->toBe('Bendigo Big Band')
        ->and($ensemble->type)->toBe(EnsembleType::BigBand)
        ->and($ensemble->type_other)->toBeNull()
        ->and($ensemble->town)->toBe('Bendigo')
        ->and($ensemble->state)->toBe('VIC');

    $membership = Membership::sole();
    expect($membership->user_id)->toBe($user->id)
        ->and($membership->ensemble_id)->toBe($ensemble->id)
        ->and($membership->role)->toBe(Role::Admin);
});

test('someone already in an ensemble can start another one and keeps the first', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $first->users()->attach($user, ['role' => Role::Member]);
    $this->actingAs($user);

    startEnsemble()->assertHasNoErrors();

    $roles = $user->ensembles()->get()->mapWithKeys(fn (Ensemble $e) => [$e->name => $e->membership->role]);

    expect($roles)->toHaveCount(2)
        ->and($roles[$first->name])->toBe(Role::Member)
        ->and($roles['Bendigo Big Band'])->toBe(Role::Admin);
});

test('there is no limit on how many ensembles someone can start', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    foreach (['One', 'Two', 'Three'] as $name) {
        startEnsemble(['ensemble_name' => $name])->assertHasNoErrors();
    }

    expect($user->ensembles()->count())->toBe(3);
});

test('starting an ensemble leaves a note for the home screen', function () {
    $this->actingAs(User::factory()->create());

    startEnsemble();

    expect(session('ensemble-created'))->toBe('Bendigo Big Band');
});

test('the home screen says the new ensemble is ready', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['ensemble-created' => 'Bendigo Big Band'])
        ->get(route('dashboard'))
        ->assertSee("Bendigo Big Band is ready, and you're looking after it.");
});

test('the home screen has no ready note without a new ensemble', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertDontSee('data-test="ensemble-created"', false);
});

test('starting an ensemble is written to the audit trail', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    startEnsemble();

    $ensemble = Ensemble::sole();
    $membership = Membership::sole();

    $activities = Activity::query()->orderBy('id')->get();

    expect($activities)->toHaveCount(3)
        ->and($activities->pluck('log_name')->unique()->all())->toBe(['ensembles'])
        ->and($activities->pluck('event')->unique()->all())->toBe(['created']);

    [$created, $joined, $allMembers] = $activities->all();

    // The person did the first two; the app starts All Members by itself (Maestro).
    expect($created->causer?->is($user))->toBeTrue()
        ->and($joined->causer?->is($user))->toBeTrue();

    expect($created->description)->toBe('Created the ensemble')
        ->and($created->subject->is($ensemble))->toBeTrue()
        ->and($created->getProperty('name'))->toBe('Bendigo Big Band')
        ->and($created->getProperty('type'))->toBe('big_band')
        ->and($created->getProperty('town'))->toBe('Bendigo');

    expect($joined->description)->toBe('Became admin of the ensemble')
        ->and($joined->subject_type)->toBe(Membership::class)
        ->and($joined->subject_id)->toBe($membership->id)
        ->and($joined->getProperty('role'))->toBe('admin');

    expect($allMembers->description)->toBe('Started the All Members group')
        ->and($allMembers->subject->is(Group::sole()))->toBeTrue()
        ->and($allMembers->causer_id)->toBeNull();
});

test('each detail is needed', function (string $field) {
    $this->actingAs(User::factory()->create());

    startEnsemble([$field => ''])->assertHasErrors($field);

    expect(Ensemble::count())->toBe(0)
        ->and(Membership::count())->toBe(0)
        ->and(Activity::count())->toBe(0);
})->with(['ensemble_name', 'ensemble_type', 'town']);

test('the type of ensemble must come from the list', function () {
    $this->actingAs(User::factory()->create());

    startEnsemble(['ensemble_type' => 'kazoo_orchestra'])->assertHasErrors('ensemble_type');

    expect(Ensemble::count())->toBe(0);
});

test('choosing Other asks what kind of ensemble it is', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::ensembles.create')
        ->assertDontSee('Tell us what kind')
        ->set('ensemble_type', 'other')
        ->assertSee('Tell us what kind');
});

test('choosing Other saves what kind of ensemble it is', function () {
    $this->actingAs(User::factory()->create());

    startEnsemble(['ensemble_type' => 'other', 'ensemble_type_other' => 'Ukulele Group'])->assertHasNoErrors();

    $ensemble = Ensemble::sole();
    expect($ensemble->type)->toBe(EnsembleType::Other)
        ->and($ensemble->type_other)->toBe('Ukulele Group');
});

test('choosing Other needs the kind of ensemble filled in', function () {
    $this->actingAs(User::factory()->create());

    startEnsemble(['ensemble_type' => 'other', 'ensemble_type_other' => ''])->assertHasErrors('ensemble_type_other');

    expect(Ensemble::count())->toBe(0);
});

test('the kind of ensemble is only kept when Other is chosen', function () {
    $this->actingAs(User::factory()->create());

    startEnsemble(['ensemble_type' => 'concert_band', 'ensemble_type_other' => 'Ukulele Group'])->assertHasNoErrors();

    expect(Ensemble::sole()->type_other)->toBeNull();
});
