<?php

use App\Enums\Role;
use App\Enums\StarSign;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Support\ProfileStory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble, with a birthday and privacy choices, and return their membership.
 */
function signJoin(Ensemble $ensemble, string $firstName, ?int $day = null, ?int $month = null, bool $hideBirthday = false, bool $hideSign = false, Role $role = Role::Member): Membership
{
    $user = User::factory()->create(['first_name' => $firstName, 'last_name' => 'Smith']);
    $user->forceFill([
        'birthday_day' => $day,
        'birthday_month' => $month,
        'hide_birthday' => $hideBirthday,
        'hide_star_sign' => $hideSign,
    ])->save();

    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

/**
 * The profile as plain sentences.
 *
 * @return list<string>
 */
function signStory(Membership $membership): array
{
    return array_map(
        fn ($sentence) => html_entity_decode(strip_tags((string) $sentence), ENT_QUOTES),
        ProfileStory::for($membership->fresh()->load('user', 'instruments'), 'band'),
    );
}

// Working out the sign

test('the star sign follows the usual dates, first and last day of each', function (int $day, int $month, StarSign $sign) {
    expect(StarSign::fromBirthday($day, $month))->toBe($sign);
})->with([
    [1, 1, StarSign::Capricorn],
    [19, 1, StarSign::Capricorn],
    [20, 1, StarSign::Aquarius],
    [18, 2, StarSign::Aquarius],
    [19, 2, StarSign::Pisces],
    [29, 2, StarSign::Pisces],
    [20, 3, StarSign::Pisces],
    [21, 3, StarSign::Aries],
    [19, 4, StarSign::Aries],
    [20, 4, StarSign::Taurus],
    [20, 5, StarSign::Taurus],
    [21, 5, StarSign::Gemini],
    [20, 6, StarSign::Gemini],
    [21, 6, StarSign::Cancer],
    [22, 7, StarSign::Cancer],
    [23, 7, StarSign::Leo],
    [22, 8, StarSign::Leo],
    [23, 8, StarSign::Virgo],
    [22, 9, StarSign::Virgo],
    [23, 9, StarSign::Libra],
    [22, 10, StarSign::Libra],
    [23, 10, StarSign::Scorpio],
    [21, 11, StarSign::Scorpio],
    [22, 11, StarSign::Sagittarius],
    [21, 12, StarSign::Sagittarius],
    [22, 12, StarSign::Capricorn],
    [31, 12, StarSign::Capricorn],
]);

test('a person with no birthday has no star sign', function () {
    $user = User::factory()->create();
    $user->forceFill(['birthday_day' => 19, 'birthday_month' => 12])->save();

    expect(User::factory()->create()->starSign())->toBeNull()
        ->and($user->starSign())->toBe(StarSign::Sagittarius)
        ->and($user->starSign()->label())->toBe('Sagittarius');
});

// The profile blurb

test('the profile tells the birthday and star sign in one sentence', function () {
    $membership = signJoin(Ensemble::factory()->create(), 'Amy', 19, 12);
    $phrase = ProfileStory::PHRASES['birthday_star_sign'][ProfileStory::variant($membership, 'birthday_star_sign')];

    expect(signStory($membership))->toHaveCount(2)
        ->and(signStory($membership)[1])->toBe(strtr($phrase, [':birthday' => '19 December', ':sign' => 'Sagittarius']));
});

test('a hidden star sign leaves just the birthday', function () {
    $membership = signJoin(Ensemble::factory()->create(), 'Amy', 19, 12, hideSign: true);
    $phrase = ProfileStory::PHRASES['birthday'][ProfileStory::variant($membership, 'birthday')];

    expect(signStory($membership)[1])->toBe(str_replace(':birthday', '19 December', $phrase))
        ->and(implode(' ', signStory($membership)))->not->toContain('Sagittarius');
});

test('a hidden birthday leaves just the star sign', function () {
    $membership = signJoin(Ensemble::factory()->create(), 'Amy', 19, 12, hideBirthday: true);
    $phrase = ProfileStory::PHRASES['star_sign'][ProfileStory::variant($membership, 'star_sign')];

    expect(signStory($membership)[1])->toBe(str_replace(':sign', 'Sagittarius', $phrase))
        ->and(implode(' ', signStory($membership)))->not->toContain('19 December');
});

test('hiding both, or having no birthday, leaves the sentence out', function () {
    $ensemble = Ensemble::factory()->create();

    expect(signStory(signJoin($ensemble, 'Amy', 19, 12, hideBirthday: true, hideSign: true)))->toHaveCount(1)
        ->and(signStory(signJoin($ensemble, 'Bob')))->toHaveCount(1);
});

test('the birthday sentence sits after the fun fact and before the phone', function () {
    $membership = signJoin(Ensemble::factory()->create(), 'Amy', 19, 12);
    $membership->forceFill(['fun_fact' => 'I juggle.', 'phone' => '0412 345 678'])->save();

    $story = signStory($membership);

    expect($story)->toHaveCount(4)
        ->and($story[1])->toContain('I juggle.')
        ->and($story[2])->toContain('Sagittarius')
        ->and($story[3])->toContain('0412 345 678');
});

test('the super admin can change the star sign wording on the Phrases page', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.phrases'))
        ->assertOk()
        ->assertSee('Birthday and star sign')
        ->assertSee('Birthday, with the star sign hidden')
        ->assertSee('Star sign, with the birthday hidden');
});

// Choosing on the profile

test('people can hide their birthday and star sign on their profile, and it is logged', function () {
    $ensemble = Ensemble::factory()->create();
    $me = signJoin($ensemble, 'Amy', 19, 12)->user;
    $me->forceFill(['current_ensemble_id' => $ensemble->id])->save();

    $this->actingAs($me)
        ->get(route('member-profile.edit'))
        ->assertOk()
        ->assertSee('Hide my birthday')
        ->assertSee('Hide my star sign');

    Livewire::test('pages::profile.edit')
        ->assertSet('hide_birthday', false)
        ->assertSet('hide_star_sign', false)
        ->set('hide_birthday', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($me->fresh()->hide_birthday)->toBeTrue()
        ->and($me->fresh()->hide_star_sign)->toBeFalse()
        ->and($me->fresh()->birthday_day)->toBe(19);

    $entry = Activity::where('description', 'Changed who sees their birthday and star sign')->sole();
    expect($entry->causer_id)->toBe($me->id)
        ->and($entry->properties['old'])->toBe(['hide_birthday' => false, 'hide_star_sign' => false])
        ->and($entry->properties['attributes'])->toBe(['hide_birthday' => true, 'hide_star_sign' => false]);

    Livewire::test('pages::profile.edit')
        ->assertSet('hide_birthday', true)
        ->set('hide_birthday', false)
        ->set('hide_star_sign', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($me->fresh()->hide_birthday)->toBeFalse()
        ->and($me->fresh()->hide_star_sign)->toBeTrue();
});

test('saving without changing the choices logs nothing about them', function () {
    $ensemble = Ensemble::factory()->create();
    $me = signJoin($ensemble, 'Amy', 19, 12, hideSign: true)->user;
    $me->forceFill(['current_ensemble_id' => $ensemble->id])->save();

    $this->actingAs($me);

    Livewire::test('pages::profile.edit')->call('save')->assertHasNoErrors();

    expect(Activity::where('subject_type', $me->getMorphClass())->count())->toBe(0);
});

// A hidden birthday stays off Home and the admin list

test('a hidden birthday is left off other people\'s Home, today\'s big card included', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $ensemble = Ensemble::factory()->create();
    $me = signJoin($ensemble, 'Me')->user;
    signJoin($ensemble, 'Shy', 12, 12, hideBirthday: true);
    signJoin($ensemble, 'Quiet', 14, 12, hideBirthday: true);
    signJoin($ensemble, 'Open', 15, 12, hideSign: true);

    $response = $this->actingAs($me)->get(route('dashboard'))->assertOk();
    $birthdays = str($response->getContent())->after('data-test="home-birthdays"')->before('data-test="home-activity"')->toString();

    expect($birthdays)->toContain('Open Smith')
        ->not->toContain('Shy')
        ->not->toContain('Quiet Smith');
});

test('you still see your own hidden birthday on Home', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Australia/Melbourne'));

    $me = signJoin(Ensemble::factory()->create(), 'Amy', 12, 12, hideBirthday: true)->user;

    $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertSee('Happy birthday, Amy!');
});

test('a hidden birthday is left off the admin birthdays list', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = signJoin($ensemble, 'Boss', role: Role::Admin)->user;
    signJoin($ensemble, 'Shy', 3, 4, hideBirthday: true);
    signJoin($ensemble, 'Open', 5, 6, hideSign: true);

    $this->actingAs($admin)
        ->get(route('admin.birthdays'))
        ->assertSee('Open Smith')
        ->assertDontSee('Shy Smith');
});
