<?php

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble with a role and return them.
 */
function eventsPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function eventsMembership(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function eventsGroup(Ensemble $ensemble, string $name, array $people = [], bool $public = true): Group
{
    $group = Group::factory()->for($ensemble)->create(['name' => $name, 'is_public' => $public]);

    foreach ($people as $person) {
        $group->memberships()->attach(eventsMembership($person, $ensemble)->id);
    }

    return $group;
}

/**
 * A day relative to today in Melbourne, as Y-m-d.
 */
function eventsDay(int $offset): string
{
    return now('Australia/Melbourne')->addDays($offset)->toDateString();
}

/**
 * A ready to save set of event boxes.
 *
 * @return array<string, mixed>
 */
function eventBoxes(array $overrides = []): array
{
    return [
        'status' => 'confirmed',
        'type' => 'performance',
        'title' => 'Christmas concert',
        'date' => eventsDay(10),
        'arrive_time' => '18:45',
        'start_time' => '19:30',
        'finish_time' => '21:30',
        'place' => 'Bendigo Town Hall, Hargreaves St, Bendigo VIC',
        'uniform' => 'Black top, black pants',
        'notes' => "Bring a stand.\nParking out the back.",
        ...$overrides,
    ];
}

function fillEvent($component, array $boxes)
{
    foreach ($boxes as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

// Where events live

test('events live under /app', function () {
    $event = Event::factory()->create();

    expect(route('events', absolute: false))->toBe('/app/events')
        ->and(route('events.past', absolute: false))->toBe('/app/events/past')
        ->and(route('events.create', absolute: false))->toBe('/app/events/create')
        ->and(route('events.show', $event, false))->toBe('/app/events/'.$event->id)
        ->and(route('events.edit', $event, false))->toBe('/app/events/'.$event->id.'/edit');
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('events'))->assertRedirect(route('login'));
});

test('events are a tab in the Ensemble section, right after Members', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsPerson($ensemble))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Members', 'data-test="events-tab"', 'Groups'], false);
});

test('the main bar has no Events pill, and the ensemble pill is lit up on events pages', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $event = Event::factory()->for($ensemble)->create();

    foreach ([route('events'), route('events.past'), route('events.create'), route('events.show', $event), route('events.edit', $event)] as $url) {
        $page = $this->actingAs($me)->get($url)->assertOk()->getContent();

        expect($page)->not->toContain('data-test="nav-events"')
            ->and($page)->toMatch('/<a\b[^>]*aria-current="page"[^>]*data-test="nav-ensemble"/s');
    }
});

test('someone in no ensemble is sent home from events', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::events.index')->assertRedirect(route('dashboard'));
});

// Seeing events

test('a friendly empty state shows when nothing is coming up', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsPerson($ensemble))
        ->get(route('events'))
        ->assertOk()
        ->assertSee('Nothing coming up yet.')
        ->assertDontSee('data-test="new-event-button"', false);

    $this->actingAs(eventsPerson($ensemble, Role::Moderator))
        ->get(route('events'))
        ->assertSee('Add a rehearsal, a gig or a get together')
        ->assertSee('data-test="new-event-button"', false);
});

test('people see upcoming events from groups they are in, soonest first', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble);
    $saxes = eventsGroup($ensemble, 'Saxophones', [$me]);
    $trumpets = eventsGroup($ensemble, 'Trumpets');

    $later = Event::factory()->for($ensemble)->create(['title' => 'Later gig', 'date' => eventsDay(20)]);
    $later->groups()->attach($saxes);
    $sooner = Event::factory()->for($ensemble)->create(['title' => 'Sooner gig', 'date' => eventsDay(2)]);
    $sooner->groups()->attach($saxes);
    $notMine = Event::factory()->for($ensemble)->create(['title' => 'Trumpet sectional']);
    $notMine->groups()->attach($trumpets);

    $this->actingAs($me)
        ->get(route('events'))
        ->assertSeeInOrder(['Sooner gig', 'Later gig'])
        ->assertDontSee('Trumpet sectional');
});

test('people added on their own see the event', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Guest);

    $event = Event::factory()->for($ensemble)->create(['title' => 'Dep needed']);
    $event->memberships()->attach(eventsMembership($me, $ensemble)->id);

    $this->actingAs($me)->get(route('events'))->assertSee('Dep needed');
    $this->actingAs($me)->get(route('events.show', $event))->assertOk();
});

test('someone who joins a group later sees its events', function () {
    $ensemble = Ensemble::factory()->create();
    $saxes = eventsGroup($ensemble, 'Saxophones');
    $event = Event::factory()->for($ensemble)->create(['title' => 'Sax sectional']);
    $event->groups()->attach($saxes);

    $newcomer = eventsPerson($ensemble);
    $this->actingAs($newcomer)->get(route('events'))->assertDontSee('Sax sectional');

    $saxes->memberships()->attach(eventsMembership($newcomer, $ensemble)->id);
    $this->actingAs($newcomer)->get(route('events'))->assertSee('Sax sectional');
});

test('admins and moderators see every event in the ensemble', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $trumpets = eventsGroup($ensemble, 'Trumpets');
    $event = Event::factory()->for($ensemble)->create(['title' => 'Trumpet sectional']);
    $event->groups()->attach($trumpets);

    $this->actingAs(eventsPerson($ensemble, $role))
        ->get(route('events'))
        ->assertSee('Trumpet sectional');
})->with([Role::Admin, Role::Moderator]);

test('events from other ensembles never show', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $other = Event::factory()->create(['title' => 'Someone else\'s gig']);

    $this->actingAs($me)->get(route('events'))->assertDontSee('Someone else&#039;s gig', false);
    $this->actingAs($me)->get(route('events.show', $other))->assertNotFound();
});

test('people can\'t open an event that isn\'t for them', function () {
    $ensemble = Ensemble::factory()->create();
    $trumpets = eventsGroup($ensemble, 'Trumpets');
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach($trumpets);

    $this->actingAs(eventsPerson($ensemble))->get(route('events.show', $event))->assertNotFound();
});

test('past events move to the past events page, most recent first', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble);
    $group = eventsGroup($ensemble, 'Everyone', [$me]);

    foreach ([['Last month', -30], ['Yesterday', -1], ['Today', 0]] as [$title, $offset]) {
        Event::factory()->for($ensemble)->create(['title' => $title, 'date' => eventsDay($offset)])->groups()->attach($group);
    }

    $this->actingAs($me)->get(route('events'))
        ->assertSee('Today')
        ->assertDontSee('Yesterday')
        ->assertDontSee('Last month');

    $this->actingAs($me)->get(route('events.past'))
        ->assertOk()
        ->assertSeeInOrder(['Yesterday', 'Last month'])
        ->assertDontSee('Today');
});

test('the past events page has a friendly empty state', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsPerson($ensemble))
        ->get(route('events.past'))
        ->assertSee('No past events yet.');
});

test('"today" follows the ensemble\'s time zone', function () {
    // 11pm on 1 March in UTC is already 2 March in Melbourne.
    Carbon::setTestNow(Carbon::parse('2027-03-01 23:00:00', 'UTC'));

    $ensemble = Ensemble::factory()->create(['timezone' => 'Australia/Melbourne']);
    $me = eventsPerson($ensemble, Role::Admin);
    Event::factory()->for($ensemble)->create(['title' => 'First of March', 'date' => '2027-03-01']);

    $this->actingAs($me)->get(route('events'))->assertDontSee('First of March');
    $this->actingAs($me)->get(route('events.past'))->assertSee('First of March');
});

test('cancelled and TBC events stay in the list with a pill', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    Event::factory()->for($ensemble)->create(['title' => 'Called off', 'status' => EventStatus::Cancelled]);
    Event::factory()->for($ensemble)->create(['title' => 'Maybe on', 'status' => EventStatus::Tbc]);

    $this->actingAs($me)->get(route('events'))
        ->assertSee('Called off')
        ->assertSee('data-test="cancelled-badge"', false)
        ->assertSee('Maybe on')
        ->assertSee('data-test="tbc-badge"', false);
});

// The event page

test('the event page shows everything about it, with a Google Maps link', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble);
    $group = eventsGroup($ensemble, 'Saxophones', [$me]);
    $event = Event::factory()->for($ensemble)->create([
        ...eventBoxes(['date' => '2030-12-14']),
        'type' => EventType::Performance,
    ]);
    $event->groups()->attach($group);

    $this->actingAs($me)->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Christmas concert')
        ->assertSee('Performance')
        ->assertSee('Confirmed')
        ->assertSee('Sat 14 Dec 2030')
        ->assertSeeInOrder(['Arrive 6:45 pm', 'Start 7:30 pm', 'Finish 9:30 pm'])
        ->assertSee('Bendigo Town Hall, Hargreaves St, Bendigo VIC')
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=Bendigo%20Town%20Hall%2C%20Hargreaves%20St%2C%20Bendigo%20VIC', false)
        ->assertSee('Black top, black pants')
        ->assertSee('Parking out the back.')
        ->assertSee('Saxophones')
        ->assertDontSee('data-test="edit-event-button"', false);
});

test('optional details are left out when empty', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $event = Event::factory()->for($ensemble)->create(['start_time' => '10:00']);

    $this->actingAs($me)->get(route('events.show', $event))
        ->assertSee('Start 10:00 am')
        ->assertDontSee('Arrive ')
        ->assertDontSee('Finish ')
        ->assertDontSee('data-test="event-uniform"', false)
        ->assertDontSee('data-test="event-notes"', false);
});

test('a cancelled event says so plainly', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $event = Event::factory()->for($ensemble)->create(['status' => EventStatus::Cancelled]);

    $this->actingAs($me)->get(route('events.show', $event))
        ->assertSee('This event is cancelled. No need to come.');
});

test('the event page hides private groups from people who can\'t see them', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble);
    $event = Event::factory()->for($ensemble)->create();
    $event->memberships()->attach(eventsMembership($me, $ensemble)->id);
    $event->groups()->attach(eventsGroup($ensemble, 'Secret committee', public: false));

    $this->actingAs($me)->get(route('events.show', $event))
        ->assertOk()
        ->assertSee($me->name)
        ->assertDontSee('Secret committee');
});

// Adding events

test('admins and moderators can add an event for groups and people', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, $role);
    $dep = eventsPerson($ensemble, Role::Guest);
    $saxes = eventsGroup($ensemble, 'Saxophones');

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes())
        ->set('group_ids', [(string) $saxes->id])
        ->set('membership_ids', [(string) eventsMembership($dep, $ensemble)->id])
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('events.show', Event::sole()));

    $event = Event::sole();

    expect($event->ensemble_id)->toBe($ensemble->id)
        ->and($event->status)->toBe(EventStatus::Confirmed)
        ->and($event->type)->toBe(EventType::Performance)
        ->and($event->title)->toBe('Christmas concert')
        ->and($event->date->toDateString())->toBe(eventsDay(10))
        ->and(substr($event->arrive_time, 0, 5))->toBe('18:45')
        ->and(substr($event->start_time, 0, 5))->toBe('19:30')
        ->and(substr($event->finish_time, 0, 5))->toBe('21:30')
        ->and($event->uniform)->toBe('Black top, black pants')
        ->and($event->groups->pluck('id')->all())->toBe([$saxes->id])
        ->and($event->memberships->pluck('id')->all())->toBe([eventsMembership($dep, $ensemble)->id]);

    $entry = Activity::where('log_name', 'events')->sole();
    expect($entry->event)->toBe('created')
        ->and($entry->causer_id)->toBe($me->id)
        ->and($entry->subject_id)->toBe($event->id)
        ->and($entry->properties['title'])->toBe('Christmas concert')
        ->and($entry->properties['group_ids'])->toBe([$saxes->id]);
})->with([Role::Admin, Role::Moderator]);

test('the All Members group is ticked to start with', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $all = Group::createAllMembersFor($ensemble);

    $this->actingAs($me);

    Livewire::test('pages::events.create')->assertSet('group_ids', [(string) $all->id]);
});

test('optional boxes can be left empty', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $group = eventsGroup($ensemble, 'Everyone');

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes(['arrive_time' => '', 'finish_time' => '', 'uniform' => '', 'notes' => '']))
        ->set('group_ids', [(string) $group->id])
        ->call('create')
        ->assertHasNoErrors();

    $event = Event::sole();
    expect($event->arrive_time)->toBeNull()
        ->and($event->finish_time)->toBeNull()
        ->and($event->uniform)->toBeNull()
        ->and($event->notes)->toBeNull();
});

test('the must-have boxes are checked', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $group = eventsGroup($ensemble, 'Everyone');

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes(['title' => '', 'date' => '', 'start_time' => '', 'place' => '', 'status' => 'maybe', 'type' => 'party']))
        ->set('group_ids', [(string) $group->id])
        ->call('create')
        ->assertHasErrors(['title', 'date', 'start_time', 'place', 'status', 'type']);

    expect(Event::count())->toBe(0);
});

test('arrival can\'t be after the start', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $group = eventsGroup($ensemble, 'Everyone');

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes(['arrive_time' => '20:00', 'start_time' => '19:30']))
        ->set('group_ids', [(string) $group->id])
        ->call('create')
        ->assertHasErrors(['arrive_time']);
});

test('an event has to be for at least one group or person', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes())
        ->set('group_ids', [])
        ->set('membership_ids', [])
        ->call('create')
        ->assertHasErrors(['group_ids']);

    expect(Event::count())->toBe(0);
});

test('groups and people from another ensemble can\'t be picked', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $elsewhere = Ensemble::factory()->create();
    $theirGroup = eventsGroup($elsewhere, 'Theirs');
    $theirPerson = eventsPerson($elsewhere);

    $this->actingAs($me);

    fillEvent(Livewire::test('pages::events.create'), eventBoxes())
        ->set('group_ids', [(string) $theirGroup->id])
        ->set('membership_ids', [(string) eventsMembership($theirPerson, $elsewhere)->id])
        ->call('create')
        ->assertHasErrors(['group_ids.0', 'membership_ids.0']);
});

test('members and guests can\'t add events', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsPerson($ensemble, $role))
        ->get(route('events.create'))
        ->assertForbidden();
})->with([Role::Member, Role::Guest]);

// Changing events

test('admins and moderators can change an event and who it is for', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, $role);
    $saxes = eventsGroup($ensemble, 'Saxophones');
    $trumpets = eventsGroup($ensemble, 'Trumpets');
    $event = Event::factory()->for($ensemble)->create(['title' => 'Old title', 'start_time' => '19:30']);
    $event->groups()->attach($saxes);

    $this->actingAs($me);

    Livewire::test('pages::events.edit', ['event' => $event])
        ->assertSet('title', 'Old title')
        ->assertSet('start_time', '19:30')
        ->assertSet('group_ids', [(string) $saxes->id])
        ->set('title', 'New title')
        ->set('group_ids', [(string) $trumpets->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('events.show', $event));

    $event->refresh();
    expect($event->title)->toBe('New title')
        ->and($event->groups->pluck('id')->all())->toBe([$trumpets->id]);

    $entry = Activity::where('log_name', 'events')->sole();
    expect($entry->event)->toBe('updated')
        ->and($entry->properties['old']['title'])->toBe('Old title')
        ->and($entry->properties['attributes']['title'])->toBe('New title')
        ->and($entry->properties['old']['group_ids'])->toBe([$saxes->id])
        ->and($entry->properties['attributes']['group_ids'])->toBe([$trumpets->id]);
})->with([Role::Admin, Role::Moderator]);

test('saving without changes logs nothing', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Admin);
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach(eventsGroup($ensemble, 'Everyone'));

    $this->actingAs($me);

    Livewire::test('pages::events.edit', ['event' => $event])->call('save')->assertHasNoErrors();

    expect(Activity::where('log_name', 'events')->count())->toBe(0);
});

test('a moderator can call an event off by setting it to Cancelled', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, Role::Moderator);
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach(eventsGroup($ensemble, 'Everyone'));

    $this->actingAs($me);

    Livewire::test('pages::events.edit', ['event' => $event])
        ->set('status', 'cancelled')
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->status)->toBe(EventStatus::Cancelled);

    $entry = Activity::where('log_name', 'events')->sole();
    expect($entry->event)->toBe('cancelled')
        ->and($entry->description)->toBe('Cancelled the event');
});

test('members and guests can\'t change events', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble, $role);
    $event = Event::factory()->for($ensemble)->create();
    $event->memberships()->attach(eventsMembership($me, $ensemble)->id);

    $this->actingAs($me)->get(route('events.edit', $event))->assertForbidden();
})->with([Role::Member, Role::Guest]);

test('admins and moderators see a Change details button', function () {
    $ensemble = Ensemble::factory()->create();
    $event = Event::factory()->for($ensemble)->create();

    $this->actingAs(eventsPerson($ensemble, Role::Moderator))
        ->get(route('events.show', $event))
        ->assertSee('data-test="edit-event-button"', false);
});

// Deleting events

test('only admins can delete an event', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsPerson($ensemble, Role::Admin);
    $event = Event::factory()->for($ensemble)->create(['title' => 'Gone soon']);
    $event->groups()->attach(eventsGroup($ensemble, 'Everyone'));

    $this->actingAs($admin);

    Livewire::test('pages::events.edit', ['event' => $event])
        ->assertSee('data-test="delete-event-button"', false)
        ->call('delete')
        ->assertRedirect(route('events'));

    expect(Event::count())->toBe(0);

    $entry = Activity::where('log_name', 'events')->sole();
    expect($entry->event)->toBe('deleted')
        ->and($entry->properties['title'])->toBe('Gone soon');
});

test('moderators can\'t delete, and are told to cancel instead', function () {
    $ensemble = Ensemble::factory()->create();
    $moderator = eventsPerson($ensemble, Role::Moderator);
    $event = Event::factory()->for($ensemble)->create();

    $this->actingAs($moderator);

    Livewire::test('pages::events.edit', ['event' => $event])
        ->assertDontSee('data-test="delete-event-button"', false)
        ->assertSee('To call this event off, set its status to Cancelled.')
        ->call('delete')
        ->assertForbidden();

    expect(Event::count())->toBe(1);
});

test('deleting a group takes it off its events', function () {
    $ensemble = Ensemble::factory()->create();
    $group = eventsGroup($ensemble, 'Saxophones');
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach($group);

    $group->delete();

    expect($event->groups()->count())->toBe(0);
});

// Performances stand out

test('performances get a solid date and a solid Performance tag, other events do not', function () {
    $ensemble = Ensemble::factory()->create();
    $me = eventsPerson($ensemble);
    $all = eventsGroup($ensemble, 'Everyone here', [$me]);

    $gig = Event::factory()->for($ensemble)->create(['title' => 'Christmas concert', 'type' => EventType::Performance, 'date' => eventsDay(3)]);
    $gig->groups()->attach($all);
    $rehearsal = Event::factory()->for($ensemble)->create(['title' => 'Tuesday rehearsal', 'type' => EventType::Rehearsal, 'date' => eventsDay(2)]);
    $rehearsal->groups()->attach($all);

    $page = $this->actingAs($me)->get(route('events'))->assertOk();

    expect(substr_count($page->getContent(), 'data-test="performance-tag"'))->toBe(1)
        ->and(substr_count($page->getContent(), 'data-test="performance-date"'))->toBe(1);

    $this->actingAs($me)->get(route('events.show', $gig))->assertSee('data-test="performance-tag"', false);
    $this->actingAs($me)->get(route('events.show', $rehearsal))->assertDontSee('data-test="performance-tag"', false);
});
