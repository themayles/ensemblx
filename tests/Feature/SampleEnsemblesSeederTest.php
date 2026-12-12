<?php

use App\Enums\EnsembleType;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\Quote;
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

test('it makes 50 ensembles unless told otherwise', function () {
    expect(SampleEnsemblesSeeder::ENSEMBLES)->toBe(50);
});

test('it goes through the rows in turn, with people in each row\'s size range', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,8,10\nrock band,3,4\n"), 5))->run();

    $concerts = Ensemble::where('type', EnsembleType::ConcertBand)->get();
    $rocks = Ensemble::where('type', EnsembleType::RockBand)->get();

    expect(Ensemble::count())->toBe(5)
        ->and($concerts)->toHaveCount(3)
        ->and($rocks)->toHaveCount(2)
        ->and(Ensemble::pluck('name')->unique())->toHaveCount(5);

    foreach ($concerts as $ensemble) {
        expect(Membership::where('ensemble_id', $ensemble->id)->count())->toBeGreaterThanOrEqual(8)->toBeLessThanOrEqual(10);
    }

    foreach ($rocks as $ensemble) {
        expect(Membership::where('ensemble_id', $ensemble->id)->count())->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(4);
    }

    foreach ([...$concerts, ...$rocks] as $ensemble) {
        expect(Membership::where('ensemble_id', $ensemble->id)->where('role', Role::Admin)->count())->toBeGreaterThanOrEqual(1)
            ->and($ensemble->contact_membership_id)->not->toBeNull()
            ->and($ensemble->email)->toEndWith('@example.com');
    }
});

test('people belong to between 1 and 5 ensembles, mostly just one', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,15,20\nChoir,10,15\n"), 6))->run();

    $perPerson = Membership::query()->selectRaw('user_id, count(*) as ensembles')->groupBy('user_id')->pluck('ensembles')->map(fn ($n) => (int) $n);

    expect($perPerson->min())->toBeGreaterThanOrEqual(1)
        ->and($perPerson->max())->toBeLessThanOrEqual(5)
        ->and($perPerson->filter(fn (int $n) => $n > 1))->not->toBeEmpty()
        ->and($perPerson->avg())->toBeLessThan(2.5);

    // Each person's account starts when they first joined, and opens on an ensemble they are in.
    foreach (User::all() as $user) {
        $joined = Membership::where('user_id', $user->id)->get();

        expect($user->created_at->toDateTimeString())->toBe($joined->min('created_at')->toDateTimeString())
            ->and($joined->pluck('ensemble_id'))->toContain($user->current_ensemble_id);
    }
});

test('every email ends in example.com and every password is Password!', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Big Band,10,12\n"), 2))->run();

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
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,20,22\n"), 1))->run();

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

    // Some quotes, said by members of this ensemble or someone outside it.
    $quotes = Quote::where('ensemble_id', $ensemble->id)->get();

    expect($quotes->count())->toBeGreaterThanOrEqual(3);

    foreach ($quotes as $quote) {
        expect($quote->said_by_name)->not->toBeEmpty()
            ->and($quote->event_id !== null || $quote->said_on !== null)->toBeTrue();

        if ($quote->said_by_membership_id !== null) {
            expect($memberships->pluck('id'))->toContain($quote->said_by_membership_id);
        }

        if ($quote->event_id !== null) {
            expect($events->pluck('id'))->toContain($quote->event_id)
                ->and($events->firstWhere('id', $quote->event_id)->date->toDateString() < $today)->toBeTrue();
        }
    }

    // The attendance numbers on Band admin have something to show.
    $stats = Attendance::forEnsemble($ensemble, $memberships);

    expect(collect($stats)->sum(fn (array $windows) => $windows[365]['counted']))->toBeGreaterThan(0);
});

test('it leaves people already on the site alone', function () {
    $richard = User::factory()->superAdmin()->create(['email' => 'boss@ensemblx.test']);
    $hash = $richard->password;

    (new SampleEnsemblesSeeder(sampleCsv("Choir,8,10\n"), 2))->run();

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

test('most people have a real birthday, day and month only, and some leave it blank', function () {
    (new SampleEnsemblesSeeder(sampleCsv("Concert Band,30,40\n"), 1))->run();

    $users = User::all();
    $withBirthday = $users->whereNotNull('birthday_day');

    expect($withBirthday)->not->toBeEmpty()
        ->and($users->whereNull('birthday_day'))->not->toBeEmpty();

    foreach ($users as $user) {
        expect($user->birthday_day === null)->toBe($user->birthday_month === null);
    }

    foreach ($withBirthday as $user) {
        expect(checkdate((int) $user->birthday_month, (int) $user->birthday_day, 2024))->toBeTrue();
    }
});
