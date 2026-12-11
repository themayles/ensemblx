<?php

use App\Enums\EnsembleType;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use App\Support\Attendance;
use Database\Seeders\SampleEnsemblesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function sampleCsv(string $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'sample');
    file_put_contents($path, "Type,Min Members,Max Members\n".$rows);

    return $path;
}

test('it never runs in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new SampleEnsemblesSeeder(sampleCsv("Concert Band,5,6\n")))->run())
        ->toThrow(RuntimeException::class, 'never runs in production');

    expect(Ensemble::count())->toBe(0)
        ->and(User::count())->toBe(0);
});

test('it makes one ensemble per row, with people in the size range', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,8,10\nrock band,3,4\n")))->run();

    $concert = Ensemble::where('type', EnsembleType::ConcertBand)->sole();
    $rock = Ensemble::where('type', EnsembleType::RockBand)->sole();

    expect(Membership::where('ensemble_id', $concert->id)->count())->toBeGreaterThanOrEqual(8)->toBeLessThanOrEqual(10)
        ->and(Membership::where('ensemble_id', $rock->id)->count())->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(4);

    foreach ([$concert, $rock] as $ensemble) {
        expect(Membership::where('ensemble_id', $ensemble->id)->where('role', Role::Admin)->count())->toBeGreaterThanOrEqual(1)
            ->and($ensemble->contact_membership_id)->not->toBeNull()
            ->and($ensemble->email)->toEndWith('@example.com');
    }
});

test('every email ends in example.com and every password is Password!', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Big Band,10,12\n")))->run();

    $users = User::all();

    expect($users)->not->toBeEmpty();

    foreach ($users as $user) {
        expect($user->email)->toEndWith('@example.com')
            ->and(Hash::check('Password!', $user->password))->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->is_super_admin)->toBeFalse()
            ->and($user->current_ensemble_id)->not->toBeNull();
    }

    expect(DB::table('invitations')->where('email', 'not like', '%@example.com')->count())->toBe(0);
});

test('it fills groups, profiles, instruments and a year of events with answers and who came', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,20,22\n")))->run();

    $ensemble = Ensemble::sole();
    $memberships = Membership::where('ensemble_id', $ensemble->id)->get();
    $allMembers = Group::where('ensemble_id', $ensemble->id)->where('is_all_members', true)->sole();
    $today = now($ensemble->timezone)->toDateString();

    // All Members holds everyone except guests.
    expect($allMembers->memberships()->pluck('ensemble_user.id')->sort()->values()->all())
        ->toBe($memberships->reject(fn (Membership $m) => $m->role === Role::Guest)->pluck('id')->sort()->values()->all());

    expect(Group::where('ensemble_id', $ensemble->id)->where('is_all_members', false)->count())->toBeGreaterThan(0)
        ->and($memberships->whereNotNull('primary_instrument')->count())->toBe($memberships->count())
        ->and(DB::table('membership_instrument')->whereIn('membership_id', $memberships->pluck('id'))->count())->toBeGreaterThanOrEqual($memberships->count());

    $events = Event::where('ensemble_id', $ensemble->id)->get();

    expect($events->filter(fn (Event $e) => $e->date->toDateString() < now($ensemble->timezone)->subMonths(10)->toDateString()))->not->toBeEmpty()
        ->and($events->filter(fn (Event $e) => $e->date->toDateString() > now($ensemble->timezone)->addMonths(4)->toDateString()))->not->toBeEmpty();

    expect(EventReply::whereIn('event_id', $events->pluck('id'))->count())->toBeGreaterThan(0)
        ->and(DB::table('event_attendances')->whereIn('event_id', $events->pluck('id'))->count())->toBeGreaterThan(0);

    // Who came is only ticked for events that have happened and weren't cancelled.
    $tickedEvents = Event::whereIn('id', DB::table('event_attendances')->select('event_id'))->get();

    foreach ($tickedEvents as $event) {
        expect($event->date->toDateString() < $today)->toBeTrue()
            ->and($event->status)->not->toBe(EventStatus::Cancelled);
    }

    // Nobody answers an event that isn't for them.
    foreach (EventReply::with('event.ensemble')->get()->random(25) as $reply) {
        expect($reply->event->isFor(Membership::findOrFail($reply->membership_id)))->toBeTrue();
    }

    // The attendance numbers on Band admin have something to show.
    $stats = Attendance::forEnsemble($ensemble, $memberships);

    expect(collect($stats)->sum(fn (array $windows) => $windows[365]['counted']))->toBeGreaterThan(0);
});

test('it leaves people already on the site alone', function () {
    $richard = User::factory()->superAdmin()->create(['email' => 'boss@ensemblx.test']);
    $hash = $richard->password;

    (new SampleEnsemblesSeeder(sampleCsv("Choir,8,10\n")))->run();

    $richard->refresh();

    expect($richard->password)->toBe($hash)
        ->and($richard->is_super_admin)->toBeTrue()
        ->and($richard->email)->toBe('boss@ensemblx.test')
        ->and(Membership::where('user_id', $richard->id)->exists())->toBeFalse()
        ->and(User::where('is_super_admin', true)->count())->toBe(1);
});

test('a file with types it does not know adds nothing and says which lines are wrong', function () {
    expect(fn () => (new SampleEnsemblesSeeder(sampleCsv("Kazoo Orchestra,3,5\nChoir,9,2\nConcert Band,5,6\n")))->run())
        ->toThrow(InvalidArgumentException::class, 'Line 2: "Kazoo Orchestra" is not an ensemble type.');

    expect(Ensemble::count())->toBe(0)
        ->and(User::count())->toBe(0);
});

test('every type in the shipped file is a real ensemble type', function () {
    $lines = array_slice(file(database_path('seeders/data/sample-ensembles.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1);
    $labels = collect(EnsembleType::cases())->map(fn (EnsembleType $type) => $type->label())->all();

    expect($lines)->not->toBeEmpty();

    foreach ($lines as $line) {
        expect($labels)->toContain(str_getcsv($line, escape: '')[0]);
    }
});
