<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Support\Birthdays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble, with a birthday if given, and return their membership.
 */
function birthdayJoin(Ensemble $ensemble, string $firstName, ?int $day = null, ?int $month = null, Role $role = Role::Member, ?User $user = null): Membership
{
    if ($user === null) {
        $user = User::factory()->create(['first_name' => $firstName, 'last_name' => 'Smith']);
        $user->forceFill(['birthday_day' => $day, 'birthday_month' => $month])->save();
    }

    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// Working out the next birthday

test('the next birthday is today, later this year, or next year', function () {
    $today = CarbonImmutable::parse('2026-12-12');

    expect(Birthdays::next(12, 12, $today)->toDateString())->toBe('2026-12-12')
        ->and(Birthdays::next(20, 12, $today)->toDateString())->toBe('2026-12-20')
        ->and(Birthdays::next(3, 1, $today)->toDateString())->toBe('2027-01-03')
        ->and(Birthdays::next(11, 12, $today)->toDateString())->toBe('2027-12-11');
});

test('29 February falls on 28 February in a year without a 29th', function () {
    expect(Birthdays::inYear(29, 2, 2027, 'Australia/Melbourne')->toDateString())->toBe('2027-02-28')
        ->and(Birthdays::inYear(29, 2, 2028)->toDateString())->toBe('2028-02-29')
        ->and(Birthdays::next(29, 2, CarbonImmutable::parse('2027-02-28'))->toDateString())->toBe('2027-02-28');
});

test('a birthday reads as day and month', function () {
    expect(Birthdays::label(19, 12))->toBe('19 December')
        ->and(User::factory()->create()->birthdayLabel())->toBeNull();
});

// Adding it on the profile

test('people add their birthday on their profile, day and month only', function () {
    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Amy')->user;

    $this->actingAs($me)
        ->get(route('member-profile.edit'))
        ->assertOk()
        ->assertSee('data-test="birthday-field"', false)
        ->assertSee('never the year');

    Livewire::test('pages::profile.edit')
        ->set('birthday_day', '29')
        ->set('birthday_month', '2')
        ->call('save')
        ->assertHasNoErrors();

    expect($me->fresh()->birthday_day)->toBe(29)
        ->and($me->fresh()->birthday_month)->toBe(2);

    $entry = Activity::where('log_name', 'profiles')->where('subject_type', $me->getMorphClass())->sole();
    expect($entry->causer_id)->toBe($me->id)
        ->and($entry->properties['old'])->toBe(['birthday_day' => null, 'birthday_month' => null])
        ->and($entry->properties['attributes'])->toBe(['birthday_day' => 29, 'birthday_month' => 2]);
});

test('the profile form starts with the saved birthday, and it can be cleared', function () {
    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Amy', 5, 7)->user;

    $this->actingAs($me);

    Livewire::test('pages::profile.edit')
        ->assertSet('birthday_day', '5')
        ->assertSet('birthday_month', '7')
        ->set('birthday_day', '')
        ->set('birthday_month', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($me->fresh()->birthday_day)->toBeNull()
        ->and($me->fresh()->birthday_month)->toBeNull()
        ->and(Activity::where('description', 'Removed their birthday')->count())->toBe(1);
});

test('saving without changing the birthday logs nothing about it', function () {
    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Amy', 5, 7)->user;

    $this->actingAs($me);

    Livewire::test('pages::profile.edit')->call('save')->assertHasNoErrors();

    expect(Activity::where('subject_type', $me->getMorphClass())->count())->toBe(0);
});

test('a birthday needs both a day and a month, and a real date', function (string $day, string $month, string $field) {
    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Amy')->user;

    $this->actingAs($me);

    Livewire::test('pages::profile.edit')
        ->set('birthday_day', $day)
        ->set('birthday_month', $month)
        ->call('save')
        ->assertHasErrors($field);

    expect($me->fresh()->birthday_day)->toBeNull();
})->with([
    'day only' => ['5', '', 'birthday_month'],
    'month only' => ['', '5', 'birthday_day'],
    '31 April' => ['31', '4', 'birthday_month'],
    '30 February' => ['30', '2', 'birthday_month'],
    'day 32' => ['32', '1', 'birthday_day'],
    'month 13' => ['1', '13', 'birthday_month'],
]);

test('the birthday belongs to the person, so it is the same in every ensemble', function () {
    $me = User::factory()->create();
    birthdayJoin(Ensemble::factory()->create(), 'Amy', user: $me);
    $second = Ensemble::factory()->create();
    birthdayJoin($second, 'Amy', user: $me);
    $me->switchEnsemble($second);

    $this->actingAs($me);

    Livewire::test('pages::profile.edit')
        ->assertSee('the same in every')
        ->set('birthday_day', '3')
        ->set('birthday_month', '9')
        ->call('save')
        ->assertHasNoErrors();

    expect($me->fresh()->birthdayLabel())->toBe('3 September');
});

// Home

test('home lists birthdays coming up in all your ensembles, soonest first, with short names', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $brass = Ensemble::factory()->create(['short_name' => 'BB']);
    $choir = Ensemble::factory()->create(['short_name' => 'CC']);
    $me = birthdayJoin($brass, 'Me')->user;
    birthdayJoin($choir, 'Me', user: $me);

    birthdayJoin($brass, 'Zoe', 20, 12);
    birthdayJoin($choir, 'Amy', 15, 12);
    birthdayJoin($brass, 'Ned', 1, 3);

    $response = $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Birthdays coming up')
        ->assertSeeInOrder(['Amy Smith', 'Tuesday 15 December', 'in 3 days', 'CC', 'Zoe Smith', 'Sunday 20 December', 'BB'])
        ->assertDontSee('data-test="home-birthdays-empty"', false);

    // Only the birthdays card: people joining also show under Recent activity.
    $birthdays = str($response->getContent())->after('data-test="home-birthdays"')->before('data-test="home-activity"')->toString();

    expect($birthdays)->not->toContain('Ned Smith');
});

test('a birthday today gets a friendly line', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;
    birthdayJoin($ensemble, 'Amy', 12, 12);
    birthdayJoin($ensemble, 'Bob', 13, 12);

    $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertSee('It&#039;s Amy&#039;s birthday today!', false)
        ->assertSeeInOrder(['Bob Smith', 'tomorrow']);
});

test('your own birthday shows too, as a happy birthday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Amy', 12, 12)->user;

    $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertSee('Happy birthday, Amy!');
});

test('someone in two of your ensembles is listed once with both', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $brass = Ensemble::factory()->create(['short_name' => 'BB']);
    $choir = Ensemble::factory()->create(['short_name' => 'CC']);
    $me = birthdayJoin($brass, 'Me')->user;
    birthdayJoin($choir, 'Me', user: $me);

    $amy = birthdayJoin($brass, 'Amy', 14, 12)->user;
    birthdayJoin($choir, 'Amy', user: $amy);

    $this->actingAs($me);

    expect(Birthdays::upcoming($me))->toHaveCount(1)
        ->and(Birthdays::upcoming($me)->first()['ensembles'])->toHaveCount(2);
});

test('home looks as far ahead as the person chose', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;
    birthdayJoin($ensemble, 'Amy', 26, 12);

    expect(Birthdays::upcoming($me))->toHaveCount(1);

    $me->forceFill(['upcoming_days' => 7])->save();

    expect(Birthdays::upcoming($me->fresh()))->toHaveCount(0);
});

test('the window runs over new year', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;
    birthdayJoin($ensemble, 'Amy', 2, 1);

    expect(Birthdays::upcoming($me)->first()['date']->toDateString())->toBe('2027-01-02');
});

test("today follows the ensemble's time zone", function () {
    // 11 pm on the 11th in London is already the 12th in Melbourne.
    $this->travelTo(CarbonImmutable::parse('2026-12-11 23:00', 'UTC'));

    $melbourne = Ensemble::factory()->create(['timezone' => 'Australia/Melbourne']);
    $london = Ensemble::factory()->create(['timezone' => 'Europe/London']);
    $me = birthdayJoin($melbourne, 'Me')->user;
    birthdayJoin($london, 'Me', user: $me);

    birthdayJoin($melbourne, 'Amy', 12, 12);
    birthdayJoin($london, 'Bob', 12, 12);

    $rows = Birthdays::upcoming($me)->keyBy(fn (array $row) => $row['user']->first_name);

    expect($rows['Amy']['days'])->toBe(0)
        ->and($rows['Bob']['days'])->toBe(1);
});

test('people with no birthday, guests whose access ended, and other ensembles are left out', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;
    birthdayJoin($ensemble, 'Blank');
    $gone = birthdayJoin($ensemble, 'Gone', 14, 12, Role::Guest);
    $gone->forceFill(['access_until' => '2026-12-01'])->save();
    $still = birthdayJoin($ensemble, 'Visiting', 14, 12, Role::Guest);
    $still->forceFill(['access_until' => '2026-12-31'])->save();
    birthdayJoin(Ensemble::factory()->create(), 'Stranger', 14, 12);

    expect(Birthdays::upcoming($me)->map(fn (array $row) => $row['user']->first_name)->all())->toBe(['Visiting']);
});

test('home shows a friendly birthday placeholder, with a link to your profile, when nobody has one coming up', function () {
    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;

    $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertDontSee('data-test="home-birthdays"', false)
        ->assertSee('data-test="home-birthdays-empty"', false)
        ->assertSee('Birthdays of your members will appear here, if they add them via their profile.')
        ->assertSee(route('member-profile.edit'));
});

// Band admin

test('the birthdays page lives under /app/admin/members', function () {
    expect(route('admin.birthdays', absolute: false))->toBe('/app/admin/members/birthdays');
});

test('admins and moderators can open it from the Members tab', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(birthdayJoin($ensemble, 'Boss', role: $role)->user)
        ->get(route('admin.members'))
        ->assertSee(route('admin.birthdays'))
        ->assertSeeInOrder(['Everyone', 'Instruments', 'Birthdays']);

    $this->get(route('admin.birthdays'))->assertOk();
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot open it', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(birthdayJoin($ensemble, 'Pat', role: $role)->user)
        ->get(route('admin.birthdays'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('it lists everyone with a birthday by month and day, January first', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $admin = birthdayJoin($ensemble, 'Boss', 12, 12, Role::Admin)->user;
    birthdayJoin($ensemble, 'Dec', 3, 12);
    birthdayJoin($ensemble, 'Jan', 20, 1);
    birthdayJoin($ensemble, 'Early', 2, 1);
    birthdayJoin($ensemble, 'Blank');
    birthdayJoin(Ensemble::factory()->create(), 'Stranger', 1, 1);
    $gone = birthdayJoin($ensemble, 'Gone', 1, 1, Role::Guest);
    $gone->forceFill(['access_until' => '2026-12-01'])->save();

    $this->actingAs($admin)
        ->get(route('admin.birthdays'))
        ->assertSeeInOrder(['January', 'Early Smith', 'Jan Smith', 'December', 'Dec Smith', 'Boss Smith'])
        ->assertSee('data-test="birthday-today"', false)
        ->assertDontSee('Blank Smith')
        ->assertDontSee('Stranger Smith')
        ->assertDontSee('Gone Smith');
});

test('it has a friendly line when nobody has added a birthday', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(birthdayJoin($ensemble, 'Boss', role: Role::Admin)->user)
        ->get(route('admin.birthdays'))
        ->assertSee('Nobody has added a birthday yet.');
});

test('a birthday today gets a big full width card at the top of the birthdays section, above the ones still to come', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = birthdayJoin($ensemble, 'Me')->user;
    birthdayJoin($ensemble, 'Amy', 12, 12);
    birthdayJoin($ensemble, 'Bob', 13, 12);

    $response = $this->actingAs($me)->get(route('dashboard'));

    $response->assertSeeInOrder([
        'data-test="home-birthdays"',
        'Birthdays coming up',
        'data-test="birthday-today-card"',
        'It&#039;s Amy&#039;s birthday today!',
        'data-test="birthday"',
        'Bob Smith',
    ], false);

    // Amy is only in the big card, not again in the list below it.
    $list = str($response->getContent())->after('data-test="birthday"')->before('data-test="home-activity"')->toString();
    expect($list)->not->toContain('Amy Smith');
});
