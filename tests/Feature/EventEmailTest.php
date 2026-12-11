<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\EventAnswerRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function mailPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): Membership
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function mailEvent(Ensemble $ensemble, array $memberships, array $attributes = []): Event
{
    $event = Event::factory()->for($ensemble)->create([
        'title' => 'Christmas concert',
        'date' => now('Australia/Melbourne')->addDays(5)->toDateString(),
        ...$attributes,
    ]);
    $event->memberships()->attach(collect($memberships)->pluck('id')->all());

    return $event;
}

// Sending

test('admins and moderators can email everyone who hasn\'t answered', function (Role $role) {
    Notification::fake();
    $ensemble = Ensemble::factory()->create();
    $sender = mailPerson($ensemble, $role);
    $amy = mailPerson($ensemble);
    $ben = mailPerson($ensemble);
    $cal = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy, $ben, $cal]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => $cal->id, 'answer' => EventAnswer::Yes]);

    $this->actingAs($sender->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertSee('Email the 2 people who haven&#039;t answered', false)
        ->call('email')
        ->assertSee('Emailed 2 people.');

    Notification::assertSentTo([$amy->user, $ben->user], EventAnswerRequest::class);
    Notification::assertNotSentTo([$cal->user, $sender->user], EventAnswerRequest::class);

    $entry = Activity::where('event', 'emailed')->sole();
    expect($entry->causer_id)->toBe($sender->user_id)
        ->and($entry->properties['membership_ids'])->toEqualCanonicalizing([$amy->id, $ben->id]);
})->with([Role::Admin, Role::Moderator]);

test('members can\'t email an event', function () {
    Notification::fake();
    $ensemble = Ensemble::factory()->create();
    $me = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$me, mailPerson($ensemble)]);

    $this->actingAs($me->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="email-box"', false)
        ->call('email')
        ->assertForbidden();

    Notification::assertNothingSent();
});

test('cancelled and past events can\'t be emailed', function (array $attributes) {
    Notification::fake();
    $ensemble = Ensemble::factory()->create();
    $admin = mailPerson($ensemble, Role::Admin);
    $event = mailEvent($ensemble, [mailPerson($ensemble)], $attributes);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="email-box"', false)
        ->call('email')
        ->assertHasErrors('email');

    Notification::assertNothingSent();
})->with([
    'cancelled' => [['status' => EventStatus::Cancelled]],
    'past' => [['date' => '2020-01-01']],
]);

test('guests whose last day has passed are not emailed', function () {
    Notification::fake();
    $ensemble = Ensemble::factory()->create();
    $admin = mailPerson($ensemble, Role::Admin);
    $gone = mailPerson($ensemble, Role::Guest);
    $gone->forceFill(['access_until' => now('Australia/Melbourne')->subDays(3)->toDateString()])->save();
    $event = mailEvent($ensemble, [$gone]);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])->assertSee('Everyone has answered.');

    Notification::assertNothingSent();
});

test('the email has the event details and two personal buttons', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band', 'short_name' => 'BBB']);
    $amy = mailPerson($ensemble, attributes: ['first_name' => 'Amy']);
    $event = mailEvent($ensemble, [$amy], [
        'date' => '2030-12-14',
        'arrive_time' => '18:45',
        'start_time' => '19:30',
        'uniform' => 'All black',
    ]);

    $mail = (new EventAnswerRequest($event, $amy))->toMail($amy->user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('BBB: Christmas concert, Sat 14 Dec 2030')
        ->and($html)->toContain('Hi Amy,')
        ->and($html)->toContain('Sat 14 Dec 2030')
        ->and($html)->toContain('arrive 6:45 pm')
        ->and($html)->toContain('start 7:30 pm')
        ->and($html)->toContain('All black')
        ->and($html)->toContain('I&#039;ll be there')
        ->and($html)->toContain('Can&#039;t make it')
        ->and($html)->toContain(e($event->answerUrl($amy, EventAnswer::Yes)))
        ->and($html)->toContain(e($event->answerUrl($amy, EventAnswer::No)));
});

test('the event email is queued', function () {
    expect(new EventAnswerRequest(Event::factory()->make(), new Membership))
        ->toBeInstanceOf(ShouldQueue::class);
});

// Answering from the email

test('opening the link records nothing until the person confirms', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble, attributes: ['first_name' => 'Amy']);
    $event = mailEvent($ensemble, [$amy]);

    $this->get($event->answerUrl($amy, EventAnswer::Yes))
        ->assertOk()
        ->assertSee('Hi Amy,')
        ->assertSee('Christmas concert')
        ->assertSee('data-test="confirm-answer"', false);

    expect(EventReply::count())->toBe(0);
});

test('confirming saves the answer without logging in', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy]);

    Livewire::test('pages::events.answer', ['event' => $event, 'membership' => $amy, 'answer' => 'no'])
        ->call('confirm')
        ->assertSee('You&#039;re down as not coming.', false);

    $reply = EventReply::sole();
    expect($reply->answer)->toBe(EventAnswer::No)
        ->and($reply->membership_id)->toBe($amy->id);

    $this->assertGuest();

    expect(Activity::where('event', 'answered')->sole()->causer_id)->toBe($amy->user_id);
});

test('people can switch answers on the page before confirming', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy]);

    Livewire::test('pages::events.answer', ['event' => $event, 'membership' => $amy, 'answer' => 'yes'])
        ->call('switchTo', 'no')
        ->call('confirm');

    expect(EventReply::sole()->answer)->toBe(EventAnswer::No);
});

test('a link with a changed address doesn\'t work', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $ben = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy, $ben]);

    $url = $event->answerUrl($amy, EventAnswer::Yes);

    $this->get(str_replace('/answer/'.$amy->id.'/', '/answer/'.$ben->id.'/', $url))->assertForbidden();
    $this->get(str_replace('/yes?', '/no?', $url))->assertForbidden();
});

test('the link stops working after the event\'s day', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy], ['date' => now('Australia/Melbourne')->toDateString()]);

    $url = $event->answerUrl($amy, EventAnswer::Yes);

    $this->get($url)->assertOk();

    Carbon::setTestNow(now('Australia/Melbourne')->addDay()->endOfDay());

    $this->get($url)->assertForbidden();
});

test('a cancelled event says so instead of asking', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy]);
    $url = $event->answerUrl($amy, EventAnswer::Yes);
    $event->update(['status' => EventStatus::Cancelled]);

    $this->get($url)
        ->assertOk()
        ->assertSee('This event has been cancelled. No need to come.')
        ->assertDontSee('data-test="confirm-answer"', false);
});

test('someone taken off the event can\'t use an old link', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = mailPerson($ensemble);
    $event = mailEvent($ensemble, [$amy]);
    $url = $event->answerUrl($amy, EventAnswer::Yes);
    $event->memberships()->detach($amy->id);

    $this->get($url)->assertNotFound();
});
