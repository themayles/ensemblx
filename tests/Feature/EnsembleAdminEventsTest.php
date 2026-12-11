<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function eventsAdminJoin(Ensemble $ensemble, Role $role = Role::Member): Membership
{
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function eventsAdminEvent(Ensemble $ensemble, array $invited, int $inDays = 3, array $attributes = []): Event
{
    $event = Event::factory()->for($ensemble)->create([
        'date' => now('Australia/Melbourne')->addDays($inDays)->toDateString(),
        ...$attributes,
    ]);
    $event->memberships()->attach(collect($invited)->pluck('id')->all());

    return $event;
}

function eventsAdminReply(Event $event, Membership $membership, EventAnswer $answer): void
{
    $reply = new EventReply;
    $reply->forceFill(['event_id' => $event->id, 'membership_id' => $membership->id, 'answer' => $answer])->save();
}

test('the events page lives under /app/admin', function () {
    expect(route('admin.events', absolute: false))->toBe('/app/admin/events');
});

test('admins and moderators can open it from the Events tab', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, $role)->user)
        ->get(route('admin.members'))
        ->assertSee('data-test="admin-events-tab"', false)
        ->assertSee(route('admin.events'));

    $this->get(route('admin.events'))->assertOk();
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot open it', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, $role)->user)
        ->get(route('admin.events'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('Add an event opens the usual event form', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, Role::Moderator)->user)
        ->get(route('admin.events'))
        ->assertSee('data-test="add-event-button"', false)
        ->assertSee(route('events.create'));
});

test('each upcoming event shows how many said yes, no, or have not answered', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsAdminJoin($ensemble, Role::Admin);
    $amy = eventsAdminJoin($ensemble);
    $ben = eventsAdminJoin($ensemble);
    $cat = eventsAdminJoin($ensemble);
    $dan = eventsAdminJoin($ensemble);
    $brass = Group::factory()->for($ensemble)->create();
    $brass->memberships()->attach([$cat->id, $dan->id]);

    $event = eventsAdminEvent($ensemble, [$amy, $ben], attributes: ['title' => 'Christmas concert']);
    $event->groups()->attach($brass->id);
    eventsAdminReply($event, $amy, EventAnswer::Yes);
    eventsAdminReply($event, $cat, EventAnswer::Yes);
    eventsAdminReply($event, $ben, EventAnswer::No);
    eventsAdminReply($event, $admin, EventAnswer::Yes); // not invited, so not counted

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.events')
        ->assertSeeInOrder(['Christmas concert', '2 yes', '1 no', '1 no answer']);
});

test('events are listed soonest first and past events are left out', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsAdminJoin($ensemble, Role::Admin);

    eventsAdminEvent($ensemble, [], 10, ['title' => 'Later gig']);
    eventsAdminEvent($ensemble, [], 0, ['title' => 'Today rehearsal']);
    eventsAdminEvent($ensemble, [], -1, ['title' => 'Yesterday rehearsal']);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.events')
        ->assertSeeInOrder(['Today rehearsal', 'Later gig'])
        ->assertDontSee('Yesterday rehearsal');
});

test('cancelled events show as cancelled instead of counts', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsAdminJoin($ensemble, Role::Admin);
    eventsAdminEvent($ensemble, [$admin], attributes: ['title' => 'Rained out', 'status' => EventStatus::Cancelled]);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.events')
        ->assertSeeInOrder(['Rained out', 'Cancelled'])
        ->assertDontSee('no answer');
});

test('events from other ensembles are not listed', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsAdminJoin($ensemble, Role::Admin);
    eventsAdminEvent(Ensemble::factory()->create(), [], attributes: ['title' => 'Someone else\'s gig']);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.events')
        ->assertDontSee('Someone else')
        ->assertSee('Nothing coming up.');
});

// Past events

test('the past events page lives under /app/admin/events', function () {
    expect(route('admin.events.past', absolute: false))->toBe('/app/admin/events/past');
});

test('Events has Coming up and Past tabs', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, Role::Admin)->user)
        ->get(route('admin.events'))
        ->assertSeeInOrder(['Coming up', 'Past'])
        ->assertSee(route('admin.events.past'));
});

test('members and guests cannot open past events', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, $role)->user)
        ->get(route('admin.events.past'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('past events show answers and how many came, most recent first', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = eventsAdminJoin($ensemble, Role::Admin);
    $amy = eventsAdminJoin($ensemble);
    $ben = eventsAdminJoin($ensemble);
    $cat = eventsAdminJoin($ensemble);

    $recent = eventsAdminEvent($ensemble, [$amy, $ben, $cat], -2, ['title' => 'Last rehearsal']);
    eventsAdminReply($recent, $amy, EventAnswer::Yes);
    eventsAdminReply($recent, $ben, EventAnswer::No);
    $recent->attendees()->attach([$amy->id, $cat->id]);

    eventsAdminEvent($ensemble, [$amy], -20, ['title' => 'Old gig']);
    eventsAdminEvent($ensemble, [$amy], 2, ['title' => 'Future gig']);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.events-past')
        ->assertSeeInOrder(['Last rehearsal', '1 yes', '1 no', '1 no answer', '2 came', 'Old gig', '0 yes', 'Nobody ticked who came'])
        ->assertDontSee('Future gig');
});

test('a friendly line shows when there are no past events', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(eventsAdminJoin($ensemble, Role::Admin)->user);

    Livewire::test('pages::admin.events-past')->assertSee('No past events yet.');
});
