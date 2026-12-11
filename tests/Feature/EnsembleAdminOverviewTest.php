<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function overviewJoin(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): Membership
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

test('members and guests cannot open the overview', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(overviewJoin($ensemble, $role)->user)
        ->get(route('admin'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('the overview has buttons for inviting, adding an event and writing a note', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(overviewJoin($ensemble, Role::Moderator)->user)
        ->get(route('admin'))
        ->assertSeeInOrder(['Invite a member', 'Add an event', 'Write a note'])
        ->assertSee(route('admin.invite'))
        ->assertSee(route('events.create'))
        ->assertSee(route('admin.notes.create'));
});

test('the overview counts members and events', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = overviewJoin($ensemble, Role::Admin);
    overviewJoin($ensemble);
    overviewJoin($ensemble, Role::Guest);
    $gone = overviewJoin($ensemble, Role::Guest);
    $gone->forceFill(['access_until' => now('Australia/Melbourne')->subDays(2)->toDateString()])->save();

    $day = fn (int $days) => now('Australia/Melbourne')->addDays($days)->toDateString();
    Event::factory()->for($ensemble)->create(['date' => $day(0)]);
    Event::factory()->for($ensemble)->create(['date' => $day(5)]);
    Event::factory()->for($ensemble)->create(['date' => $day(6), 'status' => EventStatus::Cancelled]);
    Event::factory()->for($ensemble)->create(['date' => $day(-3)]);
    Event::factory()->for($ensemble)->create(['date' => $day(-40)]);
    Event::factory()->create(['date' => $day(1)]);

    $this->actingAs($admin->user);

    $page = Livewire::test('pages::admin.overview')
        ->assertSeeInOrder(['members', 'events coming up', 'event in the last 30 days']);

    expect($page->instance()->memberCount)->toBe(3)
        ->and($page->instance()->upcomingCount)->toBe(2)
        ->and($page->instance()->recentCount)->toBe(1);
});

test('recent activity is written in plain words, newest first, ten at most', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = overviewJoin($ensemble, Role::Admin, ['first_name' => 'Jo']);
    $amy = overviewJoin($ensemble, attributes: ['first_name' => 'Amy']);
    $event = Event::factory()->for($ensemble)->create(['title' => 'Christmas concert']);
    $note = Note::factory()->for($ensemble)->create(['title' => 'Set list']);
    $theirs = Event::factory()->create(['title' => 'Someone else gig']);

    activity('events')->performedOn($event)->causedBy($admin->user)->event('created')->log('Added the event');
    activity('events')->performedOn($theirs)->causedBy($admin->user)->event('created')->log('Added the event');
    activity('notes')->performedOn($note)->causedBy($admin->user)->event('created')->log('Wrote a note');
    activity('events')->performedOn($event)->causedBy($amy->user)->event('answered')->withProperties(['answer' => EventAnswer::Yes->value])->log('Said they will be there');

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.overview')
        ->assertSeeInOrder(['Amy said yes to Christmas concert', 'Jo wrote a note: Set list', 'Jo added the event Christmas concert'])
        ->assertDontSee('Someone else gig');

    foreach (range(1, 12) as $i) {
        activity('notes')->performedOn($note)->causedBy($admin->user)->event('updated')->log('Changed a note');
    }

    expect(substr_count(Livewire::test('pages::admin.overview')->html(), 'data-test="activity-item"'))->toBe(10);
});

test('a friendly line shows when nothing has happened yet', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(overviewJoin($ensemble, Role::Admin)->user);

    Livewire::test('pages::admin.overview')->assertSee('Nothing has happened yet.');
});
