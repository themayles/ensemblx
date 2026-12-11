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
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function answersPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function answersMembership(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

/**
 * An upcoming event for a group holding the given people.
 */
function answersEvent(Ensemble $ensemble, array $people, array $attributes = []): Event
{
    $group = Group::factory()->for($ensemble)->create();

    foreach ($people as $person) {
        $group->memberships()->attach(answersMembership($person, $ensemble)->id);
    }

    $event = Event::factory()->for($ensemble)->create($attributes);
    $event->groups()->attach($group);

    return $event;
}

test('people the event is for can say yes from the event page', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertSee('Will you be there?')
        ->call('answer', 'yes')
        ->assertHasNoErrors()
        ->assertSee('You said you&#039;ll be there.', false);

    $reply = EventReply::sole();
    expect($reply->answer)->toBe(EventAnswer::Yes)
        ->and($reply->membership_id)->toBe(answersMembership($me, $ensemble)->id);

    $entry = Activity::where('log_name', 'events')->where('event', 'answered')->sole();
    expect($entry->causer_id)->toBe($me->id)
        ->and($entry->properties['answer'])->toBe('yes')
        ->and($entry->properties['old'])->toBeNull();
});

test('people can change their answer, and it is logged', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])
        ->call('answer', 'yes')
        ->call('answer', 'no')
        ->assertSee('You said you can&#039;t make it.', false);

    expect(EventReply::sole()->answer)->toBe(EventAnswer::No);

    $last = Activity::where('event', 'answered')->latest('id')->first();
    expect($last->properties['old'])->toBe('yes')
        ->and($last->properties['answer'])->toBe('no');
});

test('pressing the same answer again changes nothing', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])
        ->call('answer', 'yes')
        ->call('answer', 'yes');

    expect(EventReply::count())->toBe(1)
        ->and(Activity::where('event', 'answered')->count())->toBe(1);
});

test('people can answer straight from the events list', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);

    $this->actingAs($me);

    Livewire::test('pages::events.index')
        ->assertSee('data-test="answer-yes"', false)
        ->call('answer', $event->id, 'no')
        ->assertHasNoErrors();

    expect(EventReply::sole()->answer)->toBe(EventAnswer::No);
});

test('people added on their own can answer', function () {
    $ensemble = Ensemble::factory()->create();
    $guest = answersPerson($ensemble, Role::Guest);
    $event = Event::factory()->for($ensemble)->create();
    $event->memberships()->attach(answersMembership($guest, $ensemble)->id);

    $this->actingAs($guest);

    Livewire::test('pages::events.show', ['event' => $event])->call('answer', 'yes')->assertHasNoErrors();

    expect(EventReply::count())->toBe(1);
});

test('admins who the event isn\'t for see no answer buttons and can\'t answer', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = answersPerson($ensemble, Role::Admin);
    $event = answersEvent($ensemble, []);

    $this->actingAs($admin);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="answer-box"', false)
        ->call('answer', 'yes')
        ->assertHasErrors('answer');

    Livewire::test('pages::events.index')->assertDontSee('data-test="answer-yes"', false);

    expect(EventReply::count())->toBe(0);
});

test('cancelled events can\'t be answered', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me], ['status' => EventStatus::Cancelled]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="answer-box"', false)
        ->call('answer', 'yes')
        ->assertHasErrors('answer');

    expect(EventReply::count())->toBe(0);
});

test('past events can\'t be answered, but show what you said', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me], ['date' => now('Australia/Melbourne')->subDay()->toDateString()]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => answersMembership($me, $ensemble)->id, 'answer' => EventAnswer::Yes]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="answer-box"', false)
        ->assertSee('You said you&#039;d be there.', false)
        ->call('answer', 'no')
        ->assertHasErrors('answer');

    expect(EventReply::sole()->answer)->toBe(EventAnswer::Yes);

    $this->get(route('events.past'))->assertSee('You said yes');
});

test('an event can still be answered on its day', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me], ['date' => now('Australia/Melbourne')->toDateString()]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])->call('answer', 'yes')->assertHasNoErrors();

    expect(EventReply::count())->toBe(1);
});

test('only yes or no is accepted', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);

    $this->actingAs($me);

    Livewire::test('pages::events.show', ['event' => $event])->call('answer', 'maybe')->assertNotFound();

    expect(EventReply::count())->toBe(0);
});

test('people can\'t answer events in another ensemble from the list', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $other = Ensemble::factory()->create();
    $event = Event::factory()->for($other)->create();

    $this->actingAs($me);

    Livewire::test('pages::events.index')->call('answer', $event->id, 'yes')->assertNotFound();

    expect(EventReply::count())->toBe(0);
});

test('everyone the event is for sees who is coming, who isn\'t and who hasn\'t answered', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = answersPerson($ensemble, attributes: ['first_name' => 'Amy', 'last_name' => 'Yes']);
    $ben = answersPerson($ensemble, attributes: ['first_name' => 'Ben', 'last_name' => 'No']);
    $cal = answersPerson($ensemble, attributes: ['first_name' => 'Cal', 'last_name' => 'Quiet']);
    $dep = answersPerson($ensemble, Role::Guest, ['first_name' => 'Dee', 'last_name' => 'Dep']);
    answersPerson($ensemble, attributes: ['first_name' => 'Not', 'last_name' => 'Invited']);

    $event = answersEvent($ensemble, [$amy, $ben, $cal]);
    $event->memberships()->attach(answersMembership($dep, $ensemble)->id);

    EventReply::create(['event_id' => $event->id, 'membership_id' => answersMembership($amy, $ensemble)->id, 'answer' => EventAnswer::Yes]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => answersMembership($ben, $ensemble)->id, 'answer' => EventAnswer::No]);

    $page = $this->actingAs($cal)->get(route('events.show', $event));

    $page->assertOk()
        ->assertSee('data-test="who-is-coming"', false)
        ->assertSeeInOrder(['Coming', 'Amy Yes', 'Can&#039;t make it', 'Ben No', 'Not answered yet', 'Cal Quiet', 'Dee Dep'], false)
        ->assertDontSee('Not Invited');
});

test('the list shows which buttons are pressed', function () {
    $ensemble = Ensemble::factory()->create();
    $me = answersPerson($ensemble);
    $event = answersEvent($ensemble, [$me]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => answersMembership($me, $ensemble)->id, 'answer' => EventAnswer::Yes]);

    $this->actingAs($me)->get(route('events'))
        ->assertSee('aria-pressed="true"', false);
});
