<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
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

function cameJoin(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): Membership
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function cameEvent(Ensemble $ensemble, array $memberships, int $inDays = 0, array $attributes = []): Event
{
    $event = Event::factory()->for($ensemble)->create([
        'date' => now('Australia/Melbourne')->addDays($inDays)->toDateString(),
        ...$attributes,
    ]);
    $event->memberships()->attach(collect($memberships)->pluck('id')->all());

    return $event;
}

test('admins and moderators tick who came, from the event\'s day on', function (Role $role, int $inDays) {
    $ensemble = Ensemble::factory()->create();
    $boss = cameJoin($ensemble, $role);
    $amy = cameJoin($ensemble);
    $ben = cameJoin($ensemble);
    $event = cameEvent($ensemble, [$amy, $ben], $inDays);

    $this->actingAs($boss->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertSee('Who came?')
        ->set('came', [(string) $amy->id])
        ->call('saveAttendance')
        ->assertSee('Saved. 1 person came.');

    expect($event->attendees()->pluck('ensemble_user.id')->all())->toBe([$amy->id]);

    $entry = Activity::where('event', 'attendance')->sole();
    expect($entry->causer_id)->toBe($boss->user_id)
        ->and($entry->properties['old'])->toBe([])
        ->and($entry->properties['attributes'])->toBe([$amy->id]);
})->with([Role::Admin, Role::Moderator])->with(['today' => 0, 'last week' => -7]);

test('who came can be changed later', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $amy = cameJoin($ensemble);
    $ben = cameJoin($ensemble);
    $event = cameEvent($ensemble, [$amy, $ben], -1);
    $event->attendees()->attach($amy->id);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertSet('came', [(string) $amy->id])
        ->set('came', [(string) $ben->id])
        ->call('saveAttendance');

    expect($event->attendees()->pluck('ensemble_user.id')->all())->toBe([$ben->id]);
});

test('one tap ticks everyone who said yes', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $amy = cameJoin($ensemble);
    $ben = cameJoin($ensemble);
    $cal = cameJoin($ensemble);
    $event = cameEvent($ensemble, [$amy, $ben, $cal]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => $amy->id, 'answer' => EventAnswer::Yes]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => $ben->id, 'answer' => EventAnswer::No]);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->set('came', [(string) $cal->id])
        ->call('tickYes')
        ->assertSet('came', [(string) $cal->id, (string) $amy->id]);
});

test('the list shows what each person said', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $amy = cameJoin($ensemble, attributes: ['first_name' => 'Amy', 'last_name' => 'A']);
    $ben = cameJoin($ensemble, attributes: ['first_name' => 'Ben', 'last_name' => 'B']);
    $event = cameEvent($ensemble, [$amy, $ben]);
    EventReply::create(['event_id' => $event->id, 'membership_id' => $amy->id, 'answer' => EventAnswer::Yes]);

    $page = str($this->actingAs($admin->user)->get(route('events.show', $event))->getContent())
        ->after('data-test="who-came"')->toString();

    expect($page)->toContain('Amy A')->toContain('Said yes')->toContain('Ben B')->toContain('No answer');
});

test('nobody marks who came before the day, or for a cancelled event', function (int $inDays, array $attributes) {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $amy = cameJoin($ensemble);
    $event = cameEvent($ensemble, [$amy], $inDays, $attributes);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="who-came"', false)
        ->set('came', [(string) $amy->id])
        ->call('saveAttendance')
        ->assertForbidden();

    expect($event->attendees()->count())->toBe(0);
})->with([
    'tomorrow' => [1, []],
    'cancelled' => [-1, ['status' => EventStatus::Cancelled]],
]);

test('members and guests can\'t see or mark who came', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $me = cameJoin($ensemble, $role);
    $event = cameEvent($ensemble, [$me], -1);

    $this->actingAs($me->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->assertDontSee('data-test="who-came"', false)
        ->set('came', [(string) $me->id])
        ->call('saveAttendance')
        ->assertForbidden();

    expect($event->attendees()->count())->toBe(0);
})->with([Role::Member, Role::Guest]);

test('only people the event was for can be marked', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $amy = cameJoin($ensemble);
    $stranger = cameJoin(Ensemble::factory()->create());
    $event = cameEvent($ensemble, [$amy]);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])
        ->set('came', [(string) $amy->id, (string) $stranger->id, (string) $admin->id])
        ->call('saveAttendance');

    expect($event->attendees()->pluck('ensemble_user.id')->all())->toBe([$amy->id]);
});

test('saving without changes logs nothing', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = cameJoin($ensemble, Role::Admin);
    $event = cameEvent($ensemble, [cameJoin($ensemble)]);

    $this->actingAs($admin->user);

    Livewire::test('pages::events.show', ['event' => $event])->call('saveAttendance')->assertSee('Saved. Nobody came.');

    expect(Activity::where('event', 'attendance')->count())->toBe(0);
});
