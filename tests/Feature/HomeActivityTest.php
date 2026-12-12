<?php

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use App\Support\RecentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function activityJoin(Ensemble $ensemble, Role $role = Role::Member, array $name = []): Membership
{
    $user = User::factory()->create($name);
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function activityTexts(User $user): array
{
    return RecentActivity::for($user)->pluck('text')->all();
}

test('home shows a Recent activity card with a friendly empty state', function () {
    $me = activityJoin(Ensemble::factory()->create());

    $this->travel(15)->days();

    $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="home-left"', 'data-test="home-activity"', 'data-test="home-right"'], false)
        ->assertSee('Recent activity')
        ->assertSee('data-test="home-activity-empty"', false);
});

test('someone joining shows, but guests joining and your own joining do not', function () {
    $band = Ensemble::factory()->create(['name' => 'Bendigo Brass']);
    $me = activityJoin($band);
    activityJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);
    activityJoin($band, Role::Guest, ['first_name' => 'Gus', 'last_name' => 'Guest']);

    expect(activityTexts($me->user))->toBe(['Sam Lee joined Bendigo Brass.']);

    $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertSee('Sam Lee joined Bendigo Brass.')
        ->assertDontSee('Gus Guest');
});

test('a new event shows only when it is for you, even for admins', function () {
    $band = Ensemble::factory()->create();
    $admin = activityJoin($band, Role::Admin);

    $secret = Group::factory()->for($band)->private()->create();
    $hidden = Event::factory()->for($band)->create(['title' => 'Committee dinner']);
    $hidden->groups()->attach($secret);

    $mine = Event::factory()->for($band)->create(['title' => 'Christmas concert', 'date' => '2026-12-19']);
    $mine->memberships()->attach($admin->id);

    $texts = activityTexts($admin->user);

    expect($texts)->toContain('New event: Christmas concert, Sat 19 Dec 2026.')
        ->and(implode(' ', $texts))->not->toContain('Committee dinner');
});

test('cancelled events are left out', function () {
    $band = Ensemble::factory()->create();
    $me = activityJoin($band);

    $event = Event::factory()->for($band)->create(['title' => 'Picnic', 'status' => EventStatus::Cancelled]);
    $event->memberships()->attach($me->id);

    expect(implode(' ', activityTexts($me->user)))->not->toContain('Picnic');
});

test('a quote being added shows who added it and who said it', function () {
    $band = Ensemble::factory()->create();
    $me = activityJoin($band);
    $this->travel(15)->days();

    $adder = User::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ng']);
    $quote = Quote::factory()->for($band)->create(['said_by_name' => 'Sam Lee']);
    $quote->forceFill(['created_by' => $adder->id])->save();

    expect(activityTexts($me->user))->toBe(['Kim Ng added a quote from Sam Lee.']);
});

test('saying yes shows, saying no does not, and only for events that are for you', function () {
    $band = Ensemble::factory()->create();
    $me = activityJoin($band);
    $sam = activityJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);
    $jo = activityJoin($band, Role::Member, ['first_name' => 'Jo', 'last_name' => 'Bell']);
    $this->travel(15)->days();

    $mine = Event::factory()->for($band)->create(['title' => 'Carols']);
    $mine->memberships()->attach([$me->id, $sam->id, $jo->id]);
    $notMine = Event::factory()->for($band)->create(['title' => 'Sectional']);
    $notMine->memberships()->attach([$sam->id]);

    EventReply::create(['event_id' => $mine->id, 'membership_id' => $sam->id, 'answer' => EventAnswer::Yes]);
    EventReply::create(['event_id' => $mine->id, 'membership_id' => $jo->id, 'answer' => EventAnswer::No]);
    EventReply::create(['event_id' => $notMine->id, 'membership_id' => $sam->id, 'answer' => EventAnswer::Yes]);

    $this->travel(1)->minutes();

    expect(activityTexts($me->user))->toContain('Sam Lee is coming to Carols.')
        ->not->toContain('Jo Bell is coming to Carols.')
        ->not->toContain('Sam Lee is coming to Sectional.');
});

test('activity covers all your bands, newest first, and nothing older than two weeks', function () {
    $brass = Ensemble::factory()->create(['name' => 'Bendigo Brass']);
    $choir = Ensemble::factory()->create(['name' => 'Castlemaine Choir']);
    $me = activityJoin($brass);
    $me->user->ensembles()->attach($choir, ['role' => Role::Member]);

    activityJoin($brass, Role::Member, ['first_name' => 'Old', 'last_name' => 'Timer']);
    $this->travel(15)->days();
    activityJoin($brass, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);
    $this->travel(1)->hours();
    activityJoin($choir, Role::Member, ['first_name' => 'Jo', 'last_name' => 'Bell']);

    expect(activityTexts($me->user))->toBe([
        'Jo Bell joined Castlemaine Choir.',
        'Sam Lee joined Bendigo Brass.',
    ]);
});

test('activity from a band whose guest access has ended is not shown', function () {
    $band = Ensemble::factory()->create();
    $guest = activityJoin($band, Role::Guest);
    $guest->forceFill(['access_until' => now()->subDays(2)->toDateString()])->save();
    activityJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);

    expect(activityTexts($guest->user))->toBe([]);
});

test('at most eight lines are shown', function () {
    $band = Ensemble::factory()->create();
    $me = activityJoin($band);

    foreach (range(1, 10) as $i) {
        activityJoin($band);
    }

    expect(RecentActivity::for($me->user))->toHaveCount(RecentActivity::LIMIT);
});

test('each line carries the band pill when you are in more than one band', function () {
    $brass = Ensemble::factory()->create(['name' => 'Bendigo Brass', 'short_name' => 'BB']);
    $choir = Ensemble::factory()->create(['name' => 'Castlemaine Choir', 'short_name' => 'CC']);
    $me = activityJoin($brass);
    $me->user->ensembles()->attach($choir, ['role' => Role::Member]);
    activityJoin($brass, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);
    activityJoin($choir, Role::Member, ['first_name' => 'Jo', 'last_name' => 'Bell']);

    $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertSeeInOrder(['Jo Bell joined Castlemaine Choir.', 'data-test="home-activity-ensemble"', 'CC'], false)
        ->assertSeeInOrder(['Sam Lee joined Bendigo Brass.', 'data-test="home-activity-ensemble"', 'BB'], false);
});

test('with only one band there is no band pill on the lines', function () {
    $band = Ensemble::factory()->create();
    $me = activityJoin($band);
    activityJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee']);

    $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertSee('Sam Lee joined')
        ->assertDontSee('data-test="home-activity-ensemble"', false);
});
