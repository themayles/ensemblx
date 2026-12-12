<?php

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

/**
 * @return array<string, string>
 */
function registration(array $overrides = []): array
{
    return [
        'first_name' => 'Jo',
        'last_name' => 'Citizen',
        'email' => 'jo@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'ensemble_name' => 'Ballarat Concert Band',
        'ensemble_type' => 'concert_band',
        'town' => 'Ballarat',
        ...$overrides,
    ];
}

test('the registration page can be shown', function () {
    $this->get(route('register'))->assertOk();
});

test('the registration page explains it starts a new ensemble', function () {
    $this->get(route('register'))
        ->assertSeeInOrder([
            'This sets up a brand new ensemble, with you looking after it.',
            'Ask its leaders to send you an invitation instead.',
            'First name',
        ]);
});

test('the registration page has two steps: you, then your ensemble', function () {
    $this->get(route('register'))
        ->assertSeeInOrder([
            'Step 1 of 2: About you',
            'First name',
            'Last name',
            'Email address',
            'Password',
            'Next: your ensemble',
            'Step 2 of 2: Your ensemble',
            'Ensemble name',
            'What kind of ensemble is it?',
            'Town',
            'Create my ensemble',
        ]);
});

test('the registration page offers every type of ensemble in order', function () {
    $this->get(route('register'))
        ->assertSeeInOrder([
            'Concert Band', 'Wind Ensemble', 'Symphonic Band', 'Jazz Band', 'Big Band',
            'Orchestra', 'String Orchestra', 'Chamber Ensemble', 'Brass Band', 'Brass Ensemble',
            'Woodwind Ensemble', 'Percussion Ensemble', 'Marching Band', 'Show Band', 'Cover Band',
            'Rock Band', 'Pop Band', 'Choir', 'Other',
        ]);
});

test('the registration page does not ask for a state', function () {
    $this->get(route('register'))->assertDontSee('name="state"', false);
});

test('registering creates the person, their ensemble and makes them its admin', function () {
    $this->post(route('register.store'), registration())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::sole();
    expect($user->first_name)->toBe('Jo')
        ->and($user->last_name)->toBe('Citizen')
        ->and($user->name)->toBe('Jo Citizen')
        ->and($user->email)->toBe('jo@example.com');

    $ensemble = Ensemble::sole();
    expect($ensemble->name)->toBe('Ballarat Concert Band')
        ->and($ensemble->type)->toBe(EnsembleType::ConcertBand)
        ->and($ensemble->town)->toBe('Ballarat')
        ->and($ensemble->state)->toBe('VIC');

    $membership = Membership::sole();
    expect($membership->user_id)->toBe($user->id)
        ->and($membership->ensemble_id)->toBe($ensemble->id)
        ->and($membership->role)->toBe(Role::Admin);

    expect($user->ensembles()->sole()->membership->role)->toBe(Role::Admin);

    expect($user->current_ensemble_id)->toBe($ensemble->id);
});

test('the role is stored as a word', function () {
    $this->post(route('register.store'), registration());

    $this->assertDatabaseHas('ensemble_user', ['role' => 'admin']);
});

test('the state is always Victoria, even if someone sends another one', function () {
    $this->post(route('register.store'), registration(['state' => 'NSW']));

    expect(Ensemble::sole()->state)->toBe('VIC');
});

test('registering is written to the audit trail', function () {
    $this->post(route('register.store'), registration());

    $user = User::sole();
    $ensemble = Ensemble::sole();
    $membership = Membership::sole();

    $activities = Activity::query()->orderBy('id')->get();

    expect($activities)->toHaveCount(4)
        ->and($activities->pluck('log_name')->unique()->all())->toBe(['registration'])
        ->and($activities->pluck('event')->unique()->all())->toBe(['created']);

    [$registered, $created, $joined, $allMembers] = $activities->all();

    // The person did the first three; the app starts All Members by itself (Maestro).
    expect(collect([$registered, $created, $joined])->every(fn (Activity $activity) => $activity->causer?->is($user)))->toBeTrue();

    expect($registered->description)->toBe('Registered')
        ->and($registered->subject->is($user))->toBeTrue();

    expect($created->description)->toBe('Created the ensemble')
        ->and($created->subject->is($ensemble))->toBeTrue()
        ->and($created->getProperty('name'))->toBe('Ballarat Concert Band')
        ->and($created->getProperty('type'))->toBe('concert_band')
        ->and($created->getProperty('town'))->toBe('Ballarat');

    expect($joined->description)->toBe('Became admin of the ensemble')
        ->and($joined->subject_type)->toBe(Membership::class)
        ->and($joined->subject_id)->toBe($membership->id)
        ->and($joined->getProperty('role'))->toBe('admin');

    expect($allMembers->description)->toBe('Started the All Members group')
        ->and($allMembers->subject->is(Group::sole()))->toBeTrue()
        ->and($allMembers->causer_id)->toBeNull();
});

test('the password is not written to the audit trail', function () {
    $this->post(route('register.store'), registration(['password' => 'a-secret-pass', 'password_confirmation' => 'a-secret-pass']));

    foreach (Activity::all() as $activity) {
        expect(json_encode($activity->properties))->not->toContain('a-secret-pass');
    }
});

test('each detail is needed', function (string $field) {
    $this->post(route('register.store'), registration([$field => '']))
        ->assertSessionHasErrors($field);

    $this->assertGuest();
    expect(User::count())->toBe(0)
        ->and(Ensemble::count())->toBe(0)
        ->and(Activity::count())->toBe(0);
})->with(['first_name', 'last_name', 'email', 'password', 'ensemble_name', 'ensemble_type', 'town']);

test('the type of ensemble must come from the list', function () {
    $this->post(route('register.store'), registration(['ensemble_type' => 'kazoo_orchestra']))
        ->assertSessionHasErrors('ensemble_type');

    expect(Ensemble::count())->toBe(0);
});

test('every type on the list can be chosen', function (EnsembleType $type) {
    $this->post(route('register.store'), registration(['ensemble_type' => $type->value, 'ensemble_type_other' => 'Ukulele Group']))
        ->assertSessionHasNoErrors();

    expect(Ensemble::sole()->type)->toBe($type);
})->with(EnsembleType::cases());

test('someone who already has an account cannot register again with the same email', function () {
    User::factory()->create(['email' => 'jo@example.com']);

    $this->post(route('register.store'), registration())
        ->assertSessionHasErrors('email');

    expect(Ensemble::count())->toBe(0);
});

test('logged in people cannot reach the registration page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('register'))
        ->assertRedirect();
});

test('choosing Other asks what kind of ensemble it is', function () {
    $this->get(route('register'))
        ->assertSee('name="ensemble_type_other"', false)
        ->assertSee('Tell us what kind');
});

test('choosing Other saves what kind of ensemble it is', function () {
    $this->post(route('register.store'), registration([
        'ensemble_type' => 'other',
        'ensemble_type_other' => 'Ukulele Group',
    ]))->assertSessionHasNoErrors();

    $ensemble = Ensemble::sole();
    expect($ensemble->type)->toBe(EnsembleType::Other)
        ->and($ensemble->type_other)->toBe('Ukulele Group');

    expect(Activity::query()->where('description', 'Created the ensemble')->sole()->getProperty('type_other'))
        ->toBe('Ukulele Group');
});

test('choosing Other needs the kind of ensemble filled in', function () {
    $this->post(route('register.store'), registration([
        'ensemble_type' => 'other',
        'ensemble_type_other' => '',
    ]))->assertSessionHasErrors('ensemble_type_other');

    expect(Ensemble::count())->toBe(0);
});

test('the kind of ensemble is only kept when Other is chosen', function () {
    $this->post(route('register.store'), registration([
        'ensemble_type' => 'concert_band',
        'ensemble_type_other' => 'Ukulele Group',
    ]))->assertSessionHasNoErrors();

    expect(Ensemble::sole()->type_other)->toBeNull();
});
