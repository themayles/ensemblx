<?php

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use App\Support\ActiveMembers;
use App\Support\Birthdays;
use App\Support\RecentActivity;
use Database\Seeders\SampleEnsemblesSeeder;
use Database\Seeders\StagingSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * @param  class-string<Seeder>  $class
 */
function seedNow(string $class): void
{
    app($class)->setContainer(app())->__invoke();
}

beforeEach(function () {
    config(['app.super_admin' => [
        'first_name' => 'Pat',
        'last_name' => 'Boss',
        'email' => 'pat@ensemblx.test',
        'password' => 'a secret password',
        'ensemble' => 'Hometown Concert Band',
        'ensemble_type' => 'Concert Band',
        'town' => 'Ballarat',
    ]]);
});

test('it makes the super admin, their ensemble, and makes them its admin', function () {
    seedNow(SuperAdminSeeder::class);

    $user = User::where('email', 'pat@ensemblx.test')->sole();
    $ensemble = Ensemble::sole();

    expect($user->is_super_admin)->toBeTrue()
        ->and($user->first_name)->toBe('Pat')
        ->and($user->last_name)->toBe('Boss')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('a secret password', $user->password))->toBeTrue()
        ->and($ensemble->name)->toBe('Hometown Concert Band')
        ->and($ensemble->type)->toBe(EnsembleType::ConcertBand)
        ->and($ensemble->town)->toBe('Ballarat')
        ->and(Membership::where('user_id', $user->id)->sole()->role)->toBe(Role::Admin)
        ->and($user->currentEnsemble()?->id)->toBe($ensemble->id)
        ->and(Group::where('ensemble_id', $ensemble->id)->where('is_all_members', true)->exists())->toBeTrue();
});

test('the type can be given as its stored word too', function () {
    config(['app.super_admin.ensemble_type' => 'big_band']);

    seedNow(SuperAdminSeeder::class);

    expect(Ensemble::sole()->type)->toBe(EnsembleType::BigBand);
});

test('running it again changes nothing', function () {
    seedNow(SuperAdminSeeder::class);
    $hash = User::sole()->password;

    config(['app.super_admin.password' => 'a different password']);
    seedNow(SuperAdminSeeder::class);

    expect(User::count())->toBe(1)
        ->and(Ensemble::count())->toBe(1)
        ->and(User::sole()->password)->toBe($hash);
});

test('an account that is already there is only made the super admin', function () {
    $user = User::factory()->create(['email' => 'pat@ensemblx.test']);
    $hash = $user->password;

    seedNow(SuperAdminSeeder::class);

    $user->refresh();

    expect($user->is_super_admin)->toBeTrue()
        ->and($user->password)->toBe($hash)
        ->and(Ensemble::count())->toBe(0);
});

test('it says which settings are missing and makes nothing', function () {
    config(['app.super_admin.email' => null, 'app.super_admin.town' => '']);

    expect(fn () => seedNow(SuperAdminSeeder::class))
        ->toThrow(InvalidArgumentException::class, 'SUPER_ADMIN_EMAIL, SUPER_ADMIN_TOWN');

    expect(User::count())->toBe(0);
});

test('a type it does not know makes nothing', function () {
    config(['app.super_admin.ensemble_type' => 'Kazoo Orchestra']);

    expect(fn () => seedNow(SuperAdminSeeder::class))
        ->toThrow(InvalidArgumentException::class, 'Kazoo Orchestra');

    expect(User::count())->toBe(0);
});

test('the staging seeder makes the super admin and then the sample ensembles', function () {
    $path = tempnam(sys_get_temp_dir(), 'sample');
    file_put_contents($path, "Type,Min Members,Max Members\nChoir,8,10\n");
    app()->bind(SampleEnsemblesSeeder::class, fn () => new SampleEnsemblesSeeder($path, 2));

    seedNow(StagingSeeder::class);

    $pat = User::where('email', 'pat@ensemblx.test')->sole();

    expect($pat->is_super_admin)->toBeTrue()
        ->and(Ensemble::count())->toBe(3)
        ->and(Membership::where('user_id', $pat->id)->count())->toBe(1)
        ->and(User::where('is_super_admin', true)->count())->toBe(1);
});

test('the staging seeder puts 15 to 25 sample people and some quotes in the super admin\'s ensemble', function () {
    $path = tempnam(sys_get_temp_dir(), 'sample');
    file_put_contents($path, "Type,Min Members,Max Members\nChoir,20,25\n");
    app()->bind(SampleEnsemblesSeeder::class, fn () => new SampleEnsemblesSeeder($path, 3));

    seedNow(StagingSeeder::class);

    $ensemble = Ensemble::where('name', 'Hometown Concert Band')->sole();
    $people = Membership::where('ensemble_id', $ensemble->id)->get();

    expect($people->count())->toBeGreaterThanOrEqual(16)->toBeLessThanOrEqual(26)
        ->and($people->where('role', Role::Admin))->toHaveCount(1)
        ->and($people->where('role', Role::Moderator))->toHaveCount(2)
        ->and(User::whereIn('id', $people->pluck('user_id'))->where('email', 'like', '%@example.com')->count())->toBe($people->count() - 1)
        ->and(Quote::where('ensemble_id', $ensemble->id)->count())->toBeGreaterThanOrEqual(3)
        ->and(Membership::query()->selectRaw('count(*) as n')->groupBy('user_id')->pluck('n')->max())->toBeLessThanOrEqual(5);

    // They are in the All Members group like everyone else.
    $allMembers = $ensemble->groups()->where('is_all_members', true)->sole();

    expect($allMembers->memberships()->count())->toBe($people->count());

    // Filled out like the sample ensembles: groups, a year of events with answers and who came.
    $pat = User::where('email', 'pat@ensemblx.test')->sole();
    $mine = $people->firstWhere('user_id', $pat->id);
    $today = now($ensemble->timezone)->toDateString();
    $events = Event::where('ensemble_id', $ensemble->id)->get();

    expect($ensemble->groups()->count())->toBeGreaterThan(1)
        ->and($events->filter(fn (Event $e) => $e->date->toDateString() < $today))->not->toBeEmpty()
        ->and($events->filter(fn (Event $e) => $e->date->toDateString() >= $today))->not->toBeEmpty()
        ->and(EventReply::whereIn('event_id', $events->pluck('id'))->count())->toBeGreaterThan(0)
        ->and(DB::table('event_attendances')->whereIn('event_id', $events->pluck('id'))->where('membership_id', $mine->id)->count())->toBeGreaterThan(0)
        ->and($ensemble->fresh()->rehearsal_address)->not->toBeEmpty();

    // Every part of Home has something for the super admin.
    expect(Birthdays::upcoming($pat))->not->toBeEmpty()
        ->and(RecentActivity::for($pat))->not->toBeEmpty()
        ->and(ActiveMembers::for($pat))->not->toBeEmpty()
        ->and(Event::forMembership($mine)->whereDate('date', '>=', $today)->whereDate('date', '<=', now($ensemble->timezone)->addDays(14)->toDateString())->exists())->toBeTrue();
});

test('the staging seeder never runs in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => seedNow(StagingSeeder::class))->toThrow(RuntimeException::class);

    expect(User::count())->toBe(0);
});
