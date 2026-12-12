<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function homeJoin(User $user, Ensemble $ensemble, Role $role = Role::Member): Membership
{
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

/**
 * An event for this person, so many days from today in Melbourne.
 */
function homeEvent(Membership $membership, int $inDays, array $attributes = []): Event
{
    $event = Event::factory()->for($membership->ensemble)->create([
        'date' => now('Australia/Melbourne')->addDays($inDays)->toDateString(),
        ...$attributes,
    ]);
    $event->memberships()->attach($membership->id);

    return $event;
}

// The setting

test('people see their events for the next 14 days to start with', function () {
    expect(User::factory()->create()->fresh()->upcoming_days)->toBe(14);
});

test('the Home page settings tab changes how many days ahead to look', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('home-settings.edit'))
        ->assertOk()
        ->assertSee('How many days ahead?');

    Livewire::test('pages::settings.home')
        ->assertSet('upcoming_days', '14')
        ->set('upcoming_days', '30')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->upcoming_days)->toBe(30);

    $entry = Activity::where('log_name', 'settings')->sole();
    expect($entry->properties['old']['upcoming_days'])->toBe(14)
        ->and($entry->properties['attributes']['upcoming_days'])->toBe(30);
});

test('the number of days must be from 1 to 90', function (mixed $days) {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.home')
        ->set('upcoming_days', $days)
        ->call('save')
        ->assertHasErrors('upcoming_days');

    expect($user->fresh()->upcoming_days)->toBe(14);
})->with(['0', '91', '', 'lots']);

test('the settings tabs include Home page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('appearance.edit'))
        ->assertSee('data-test="home-settings-tab"', false);
});

// The home page list

test('the home page lists your events from all your ensembles, soonest first, with short names', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create(['name' => 'Bendigo Brass', 'short_name' => 'BB']));
    $choir = homeJoin($me, Ensemble::factory()->create(['name' => 'Castlemaine Choir', 'short_name' => 'CC']));

    homeEvent($brass, 5, ['title' => 'Brass rehearsal']);
    homeEvent($choir, 2, ['title' => 'Choir rehearsal']);
    homeEvent($brass, 0, ['title' => 'Today thing']);

    $this->actingAs($me)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Coming up in the next 14 days')
        ->assertSeeInOrder(['Today thing', 'BB', 'Choir rehearsal', 'CC', 'Brass rehearsal', 'BB'])
        ->assertDontSee('data-test="home-events-empty"', false);
});

test('events past the chosen number of days are left out', function () {
    $me = User::factory()->create();
    $me->forceFill(['upcoming_days' => 7])->save();
    $brass = homeJoin($me, Ensemble::factory()->create());

    homeEvent($brass, 7, ['title' => 'In a week', 'type' => EventType::Performance]);
    homeEvent($brass, 8, ['title' => 'Too far off']);
    homeEvent($brass, -1, ['title' => 'Yesterday']);

    // Only the events column: new events also show up under Recent activity.
    $events = str($this->actingAs($me)->get(route('dashboard'))->getContent())->after('data-test="home-right"')->toString();

    expect($events)
        ->toContain('Coming up in the next 7 days')
        ->toContain('In a week')
        ->not->toContain('Too far off')
        ->not->toContain('Yesterday');
});

test('only events that are for you show, even for admins', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create(), Role::Admin);

    Event::factory()->for($brass->ensemble)->create(['title' => 'Not for me']);
    homeEvent($brass, 3, ['title' => 'For me']);

    $this->actingAs($me)->get(route('dashboard'))
        ->assertSee('For me')
        ->assertDontSee('Not for me');
});

test('a guest whose last day has passed doesn\'t see that ensemble\'s events', function () {
    $me = User::factory()->create();
    $gig = homeJoin($me, Ensemble::factory()->create(), Role::Guest);
    $gig->forceFill(['access_until' => now('Australia/Melbourne')->subDays(2)->toDateString()])->save();

    homeEvent($gig, 3, ['title' => 'Old gig']);

    $this->actingAs($me)->get(route('dashboard'))->assertDontSee('Old gig');
});

test('with nothing coming up the quiet message shows', function () {
    $me = User::factory()->create();
    homeJoin($me, Ensemble::factory()->create());

    $this->actingAs($me)->get(route('dashboard'))
        ->assertSee('data-test="home-events-empty"', false)
        ->assertDontSee('data-test="home-upcoming"', false);
});

// Next performance

test('each ensemble with no performance in that time shows its next one', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create(['short_name' => 'BB']));
    $choir = homeJoin($me, Ensemble::factory()->create(['short_name' => 'CC']));
    $jazz = homeJoin($me, Ensemble::factory()->create(['short_name' => 'JZ']));

    homeEvent($brass, 3, ['title' => 'Brass gig soon', 'type' => EventType::Performance]);
    homeEvent($brass, 40, ['title' => 'Brass gig later', 'type' => EventType::Performance]);
    homeEvent($choir, 30, ['title' => 'Choir concert', 'type' => EventType::Performance]);
    homeEvent($choir, 50, ['title' => 'Choir second concert', 'type' => EventType::Performance]);
    homeEvent($jazz, 20, ['title' => 'Jazz called off', 'type' => EventType::Performance, 'status' => EventStatus::Cancelled]);
    homeEvent($jazz, 25, ['title' => 'Jazz rehearsal', 'type' => EventType::Rehearsal]);

    $page = $this->actingAs($me)->get(route('dashboard'));

    $page->assertSee('data-test="home-next-performances"', false)
        ->assertSee('Next performance');

    $next = str($page->getContent())->after('data-test="home-next-performances"')->toString();

    expect($next)->toContain('Choir concert')
        ->not->toContain('Choir second concert')
        ->not->toContain('Brass gig later')
        ->not->toContain('Jazz called off')
        ->not->toContain('Jazz rehearsal');
});

test('a cancelled performance in that time doesn\'t count as one', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create());

    homeEvent($brass, 3, ['title' => 'Called off gig', 'type' => EventType::Performance, 'status' => EventStatus::Cancelled]);
    homeEvent($brass, 30, ['title' => 'Real next gig', 'type' => EventType::Performance]);

    $next = str($this->actingAs($me)->get(route('dashboard'))->getContent())->after('data-test="home-next-performances"')->toString();

    expect($next)->toContain('Real next gig');
});

test('no next performance section when every ensemble has one in that time', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create());

    homeEvent($brass, 3, ['type' => EventType::Performance]);
    homeEvent($brass, 30, ['title' => 'Later gig', 'type' => EventType::Performance]);

    // Only the events column: new events also show up under Recent activity.
    $events = str($this->actingAs($me)->get(route('dashboard'))->getContent())->after('data-test="home-right"')->toString();

    expect($events)
        ->not->toContain('data-test="home-next-performances"')
        ->not->toContain('Later gig');
});

// Answering from the home page

test('people can say yes or no from the home page, in any of their ensembles', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create());
    $choir = homeJoin($me, Ensemble::factory()->create());

    $soon = homeEvent($choir, 2);
    $nextGig = homeEvent($brass, 60, ['type' => EventType::Performance]);

    $this->actingAs($me);

    Livewire::test('pages::home.upcoming')
        ->assertSee('data-test="answer-yes"', false)
        ->call('answer', $soon->id, 'yes')
        ->call('answer', $nextGig->id, 'no')
        ->assertHasNoErrors();

    expect(EventReply::where('event_id', $soon->id)->sole()->answer)->toBe(EventAnswer::Yes)
        ->and(EventReply::where('event_id', $soon->id)->sole()->membership_id)->toBe($choir->id)
        ->and(EventReply::where('event_id', $nextGig->id)->sole()->answer)->toBe(EventAnswer::No);
});

test('events in ensembles you are not in can\'t be answered from the home page', function () {
    $me = User::factory()->create();
    homeJoin($me, Ensemble::factory()->create());
    $elsewhere = Event::factory()->create();

    $this->actingAs($me);

    Livewire::test('pages::home.upcoming')->call('answer', $elsewhere->id, 'yes')->assertNotFound();

    expect(EventReply::count())->toBe(0);
});

test('opening an event from another of your ensembles switches to it', function () {
    $me = User::factory()->create();
    $brass = homeJoin($me, Ensemble::factory()->create());
    $choir = homeJoin($me, Ensemble::factory()->create());
    $me->switchEnsemble($brass->ensemble);

    $event = homeEvent($choir, 2, ['title' => 'Choir night']);

    $this->actingAs($me)->get(route('events.show', $event))->assertOk()->assertSee('Choir night');

    expect($me->fresh()->current_ensemble_id)->toBe($choir->ensemble_id);
});
