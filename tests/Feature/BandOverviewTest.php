<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use App\Support\ActiveMembers;
use App\Support\Birthdays;
use App\Support\RandomQuote;
use App\Support\RecentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function bandOverviewJoin(User $user, Ensemble $ensemble, Role $role = Role::Member): Membership
{
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function bandOverviewEvent(Membership $membership, string $title, int $inDays = 2): Event
{
    $event = Event::factory()->for($membership->ensemble)->create([
        'title' => $title,
        'date' => now('Australia/Melbourne')->addDays($inDays)->toDateString(),
    ]);
    $event->memberships()->attach($membership->id);

    return $event;
}

/**
 * Someone in two bands, looking at the first. Each band has a quote, an event,
 * a new member and a member with a birthday tomorrow.
 *
 * @return array{0: User, 1: Ensemble, 2: Ensemble}
 */
function bandOverviewTwoBands(): array
{
    $me = User::factory()->create();
    $brass = Ensemble::factory()->create(['name' => 'Ballarat Brass', 'short_name' => 'BB']);
    $strings = Ensemble::factory()->create(['name' => 'Geelong Strings', 'short_name' => 'GS']);

    $tomorrow = now('Australia/Melbourne')->addDay();

    foreach ([[$brass, 'Brass'], [$strings, 'Strings']] as [$band, $word]) {
        $mine = bandOverviewJoin($me, $band);
        bandOverviewEvent($mine, $word.' rehearsal');
        Quote::factory()->for($band)->create(['body' => $word.' quote here', 'said_by_name' => $word.' Speaker']);
        bandOverviewJoin(User::factory()->create([
            'first_name' => $word,
            'last_name' => 'Newbie',
            'birthday_day' => $tomorrow->day,
            'birthday_month' => $tomorrow->month,
            'last_seen_at' => now(),
        ]), $band);
    }

    $me->forceFill(['current_ensemble_id' => $brass->id])->save();

    return [$me->fresh(), $brass, $strings];
}

test('the band section has an Overview tab, first, ahead of Members', function () {
    [$me] = bandOverviewTwoBands();

    $this->actingAs($me)
        ->get(route('ensemble.overview'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="ensemble-heading"', 'Ballarat Brass', 'data-test="overview-tab"', 'Members', 'data-test="events-tab"'], false);
});

test('the band overview uses the same layout as Home', function () {
    [$me] = bandOverviewTwoBands();

    $this->actingAs($me)
        ->get(route('ensemble.overview'))
        ->assertSeeInOrder([
            'data-test="home-left"',
            'data-test="home-overview-heading"',
            'data-test="home-quote"',
            'data-test="home-birthdays"',
            'data-test="home-activity"',
            'data-test="home-active"',
            'data-test="home-right"',
            'data-test="home-upcoming"',
        ], false)
        ->assertSee("What's happening", false);
});

test('the band overview only shows the band you are looking at', function () {
    [$me] = bandOverviewTwoBands();

    $this->actingAs($me)
        ->get(route('ensemble.overview'))
        ->assertSee('Brass quote here')
        ->assertDontSee('Strings quote here')
        ->assertSee('Brass rehearsal')
        ->assertDontSee('Strings rehearsal')
        ->assertSee('Brass Newbie')
        ->assertDontSee('Strings Newbie');
});

test('the band overview leaves off band name pills, since it is all one band', function () {
    [$me] = bandOverviewTwoBands();

    $this->actingAs($me)
        ->get(route('ensemble.overview'))
        ->assertDontSee('data-test="home-quote-ensemble"', false)
        ->assertDontSee('data-test="birthday-ensemble"', false)
        ->assertDontSee('data-test="home-activity-ensemble"', false);
});

test('switching band switches the overview', function () {
    [$me, , $strings] = bandOverviewTwoBands();

    $this->actingAs($me)->post(route('ensembles.switch', $strings));

    $this->actingAs($me->fresh())
        ->get(route('ensemble.overview'))
        ->assertSee('Geelong Strings')
        ->assertSee('Strings rehearsal')
        ->assertDontSee('Brass rehearsal');
});

test('Home still shows every band', function () {
    [$me] = bandOverviewTwoBands();

    $this->actingAs($me)
        ->get(route('dashboard'))
        ->assertSee('Your ensemblx overview')
        ->assertSee('Brass rehearsal')
        ->assertSee('Strings rehearsal')
        ->assertSee('Brass Newbie')
        ->assertSee('Strings Newbie');
});

test('the band overview has friendly empty states', function () {
    $me = User::factory()->create();
    bandOverviewJoin($me, Ensemble::factory()->create(['name' => 'Quiet Quartet']));

    $this->actingAs($me)
        ->get(route('ensemble.overview'))
        ->assertOk()
        ->assertSee('data-test="home-birthdays-empty"', false)
        ->assertSee('All quiet in Quiet Quartet for the last couple of weeks.')
        ->assertSee('data-test="home-active-empty"', false)
        ->assertSee('data-test="home-events-empty"', false);
});

test('someone in no band is sent home from the overview', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensemble.overview'))
        ->assertRedirect(route('dashboard'));
});

test('the overview needs you to be logged in', function () {
    $this->get(route('ensemble.overview'))->assertRedirect(route('login'));
});

test('looking at one band never reaches a band you are not in', function () {
    [$me] = bandOverviewTwoBands();
    $other = Ensemble::factory()->create();
    Quote::factory()->for($other)->create(['body' => 'Not yours']);

    expect($me->openEnsembles($other))->toBeEmpty()
        ->and(RandomQuote::for($me, $other))->toBeNull()
        ->and(RecentActivity::for($me, $other))->toBeEmpty()
        ->and(Birthdays::upcoming($me, $other))->toBeEmpty()
        ->and(ActiveMembers::for($me, $other))->toBeEmpty();
});

test('the overview pieces can be narrowed to one band', function () {
    [$me, $brass] = bandOverviewTwoBands();

    expect($me->openEnsembles($brass)->pluck('id')->all())->toBe([$brass->id])
        ->and(RandomQuote::for($me, $brass)?->body)->toBe('Brass quote here')
        ->and(Birthdays::upcoming($me, $brass)->map(fn ($row) => $row['user']->first_name)->all())->toBe(['Brass'])
        ->and(ActiveMembers::for($me, $brass)->pluck('name')->all())->toBe(['Brass Newbie'])
        ->and(RecentActivity::for($me, $brass)->pluck('ensemble.id')->unique()->all())->toBe([$brass->id]);
});
