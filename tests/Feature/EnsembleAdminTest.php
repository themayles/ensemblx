<?php

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Instrument;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use App\Support\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble, joined a long time ago, and return their membership.
 */
function adminJoin(Ensemble $ensemble, Role $role = Role::Member, array $attributes = [], string $joined = '2020-01-01 00:00:00'): Membership
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    $membership = Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
    Membership::whereKey($membership->id)->update(['created_at' => $joined]);

    return $membership->fresh();
}

/**
 * A past event for these people, with who came ticked.
 */
function adminEvent(Ensemble $ensemble, array $invited, array $came, int $daysAgo, array $attributes = []): Event
{
    $event = Event::factory()->for($ensemble)->create([
        'date' => now('Australia/Melbourne')->subDays($daysAgo)->toDateString(),
        ...$attributes,
    ]);
    $event->memberships()->attach(collect($invited)->pluck('id')->all());
    $event->attendees()->attach(collect($came)->pluck('id')->all());

    return $event;
}

// Who sees it

test('the admin section lives under /app', function () {
    expect(route('admin', absolute: false))->toBe('/app/admin')
        ->and(route('admin.members', absolute: false))->toBe('/app/admin/members');
});

test('admins and moderators see the Admin button just before Profile at the end of the menu bar, named with the ensemble word and a capital A', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $page = $this->actingAs(adminJoin($ensemble, $role)->user)->get(route('dashboard'))->getContent();

    preg_match_all('/data-test="nav-([a-z\-]+)"/', $page, $matches);
    expect(array_slice($matches[1], -2))->toBe(['admin', 'member-profile']);

    preg_match('/<a\b[^>]*data-test="nav-admin"[^>]*>(.*?)<\/a>/s', $page, $match);
    expect(trim(strip_tags($match[1] ?? '')))->toBe(ucfirst($ensemble->word()).' Admin');
})->with([Role::Admin, Role::Moderator]);

test('the admin button is marked while you are in the admin section', function () {
    $ensemble = Ensemble::factory()->create();

    $page = $this->actingAs(adminJoin($ensemble, Role::Admin)->user)->get(route('admin.members'))->getContent();

    preg_match('/<a\b[^>]*data-test="nav-admin"[^>]*>/s', $page, $admin);
    preg_match('/<a\b[^>]*data-test="nav-ensemble"[^>]*>/s', $page, $ensembleLink);

    expect($admin[0] ?? '')->toContain('aria-current="page"')
        ->and($ensembleLink[0] ?? '')->not->toContain('aria-current');
});

test('members and guests do not see the admin button', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(adminJoin($ensemble, $role)->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="nav-admin"', false);
})->with([Role::Member, Role::Guest]);

test('members and guests cannot open the admin section', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(adminJoin($ensemble, $role)->user)
        ->get(route('admin.members'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('the admin section opens on Overview', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(adminJoin($ensemble, Role::Admin)->user)
        ->get(route('admin'))
        ->assertOk()
        ->assertSee('data-test="admin-overview-tab"', false)
        ->assertSee('At a glance');
});

test('guests are sent to log in', function () {
    $this->get(route('admin.members'))->assertRedirect(route('login'));
});

test('someone in no ensemble goes home', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.members'))
        ->assertRedirect(route('dashboard'));
});

test('it shows the ensemble being looked at, not another one the person runs', function () {
    $mine = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $admin = adminJoin($mine, Role::Admin);
    $other->users()->attach($admin->user, ['role' => Role::Admin]);
    adminJoin($other, attributes: ['first_name' => 'Zelda']);
    $admin->user->forceFill(['current_ensemble_id' => $mine->id])->save();

    $this->actingAs($admin->user)
        ->get(route('admin.members'))
        ->assertOk()
        ->assertDontSee('Zelda');
});

// Members list

test('everyone in the ensemble is listed A to Z as cards, linking to their details', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Admin, ['first_name' => 'Mia', 'last_name' => 'Admin']);
    $zoe = adminJoin($ensemble, attributes: ['first_name' => 'Zoe', 'last_name' => 'Brown']);
    adminJoin($ensemble, Role::Guest, ['first_name' => 'Alf', 'last_name' => 'Guest']);

    $this->actingAs($admin->user)
        ->get(route('admin.members'))
        ->assertOk()
        ->assertSeeInOrder(['Alf Guest', 'Mia Admin', 'Zoe Brown'])
        ->assertSee(route('admin.member', $zoe->id, absolute: false));
});

// Attendance

test('attendance is the share of counted events each person came to, per window', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Admin);
    $amy = adminJoin($ensemble);

    adminEvent($ensemble, [$amy], [$amy], 10);
    adminEvent($ensemble, [$amy], [$admin], 60);
    adminEvent($ensemble, [$amy], [$amy], 150);
    adminEvent($ensemble, [$amy], [$admin], 300);
    adminEvent($ensemble, [$amy], [$amy], 400);

    $tally = Attendance::forEnsemble($ensemble, collect([$amy]))[$amy->id];

    expect($tally)->toBe([
        30 => ['came' => 1, 'counted' => 1],
        90 => ['came' => 1, 'counted' => 2],
        180 => ['came' => 2, 'counted' => 3],
        365 => ['came' => 2, 'counted' => 4],
    ])
        ->and(Attendance::percent($tally[90]))->toBe(50)
        ->and(Attendance::percent($tally[180]))->toBe(67);
});

test('cancelled, Social and Other events do not count', function (array $attributes) {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);

    adminEvent($ensemble, [$amy], [$amy], 5, $attributes);

    expect(Attendance::forEnsemble($ensemble, collect([$amy]))[$amy->id][365])->toBe(['came' => 0, 'counted' => 0]);
})->with([
    'cancelled' => [['status' => EventStatus::Cancelled]],
    'social' => [['type' => EventType::Social]],
    'other' => [['type' => EventType::Other]],
]);

test('performances, rehearsals and meetings count', function (EventType $type) {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);

    adminEvent($ensemble, [$amy], [$amy], 5, ['type' => $type]);

    expect(Attendance::forEnsemble($ensemble, collect([$amy]))[$amy->id][30])->toBe(['came' => 1, 'counted' => 1]);
})->with([EventType::Performance, EventType::Rehearsal, EventType::Meeting]);

test('events where nobody ticked who came do not count', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);

    adminEvent($ensemble, [$amy], [], 5);

    expect(Attendance::forEnsemble($ensemble, collect([$amy]))[$amy->id][30])->toBe(['came' => 0, 'counted' => 0]);
});

test('only events the person was invited to count, through a group or on their own', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);
    $ben = adminJoin($ensemble);
    $brass = Group::factory()->for($ensemble)->create();
    $brass->memberships()->attach($amy->id);

    $byGroup = adminEvent($ensemble, [], [$amy], 5);
    $byGroup->groups()->attach($brass->id);
    adminEvent($ensemble, [$ben], [$ben], 6);

    $tallies = Attendance::forEnsemble($ensemble, collect([$amy, $ben]));

    expect($tallies[$amy->id][30])->toBe(['came' => 1, 'counted' => 1])
        ->and($tallies[$ben->id][30])->toBe(['came' => 1, 'counted' => 1]);
});

test('events before someone joined do not count against them', function () {
    $ensemble = Ensemble::factory()->create();
    $newbie = adminJoin($ensemble, joined: now()->subDays(20)->toDateTimeString());

    $oldTimer = adminJoin($ensemble);

    adminEvent($ensemble, [$newbie, $oldTimer], [$oldTimer], 40);
    adminEvent($ensemble, [$newbie], [$newbie], 10);

    expect(Attendance::forEnsemble($ensemble, collect([$newbie]))[$newbie->id][90])->toBe(['came' => 1, 'counted' => 1]);
});

test('future events do not count', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);

    adminEvent($ensemble, [$amy], [$amy], -3);

    expect(Attendance::forEnsemble($ensemble, collect([$amy]))[$amy->id][30])->toBe(['came' => 0, 'counted' => 0]);
});

test('each card shows the main instrument and the last 30 days, or says when there are no events', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Admin, ['first_name' => 'Mia']);
    $amy = adminJoin($ensemble, attributes: ['first_name' => 'Amy']);
    $amy->forceFill(['primary_instrument' => Instrument::Trumpet])->save();

    adminEvent($ensemble, [$amy], [$amy], 10);
    adminEvent($ensemble, [$amy], [$admin], 60);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.members')
        ->assertSeeInOrder(['Amy', 'Trumpet', '100%', 'last 30 days', 'Mia', 'No main instrument yet', 'No events', 'last 30 days'])
        ->assertDontSee('50%');
});

// Member details

test('the details page shows everything about the person in a table', function () {
    $ensemble = Ensemble::factory()->create(['timezone' => 'Australia/Melbourne']);
    $admin = adminJoin($ensemble, Role::Admin);
    $amy = adminJoin($ensemble, attributes: ['first_name' => 'Amy', 'last_name' => 'Lee', 'email' => 'amy@example.com'], joined: '2024-03-05 01:00:00');
    $amy->forceFill(['phone' => '0400 111 222', 'town' => 'Bendigo', 'fun_fact' => 'I once played for the Queen', 'primary_instrument' => Instrument::Trumpet])->save();
    $amy->instruments()->create(['instrument' => Instrument::Cornet]);
    $amy->instruments()->create(['instrument' => Instrument::Trumpet]);
    $secret = Group::factory()->for($ensemble)->create(['name' => 'Committee', 'is_public' => false]);
    $secret->memberships()->attach($amy->id);
    adminEvent($ensemble, [$amy], [$amy], 10);
    adminEvent($ensemble, [$amy], [$admin], 100);

    $this->actingAs($admin->user)
        ->get(route('admin.member', $amy->id))
        ->assertOk()
        ->assertSeeInOrder([
            'Amy Lee',
            'Role', 'Member',
            'Email', 'amy@example.com',
            'Phone', '0400 111 222',
            'Town', 'Bendigo',
            'Main instrument', 'Trumpet',
            'Plays', 'Trumpet, Cornet',
            'Groups', 'Committee',
            'Joined', 'Tue 5 Mar 2024',
            'Fun fact', 'I once played for the Queen',
            'Came, last 30 days', '100% (1 of 1)',
            'Came, last 90 days', '100% (1 of 1)',
            'Came, last 180 days', '50% (1 of 2)',
        ]);
});

test('blank details say Not given, and guests show their last day', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Admin);
    $guest = adminJoin($ensemble, Role::Guest);
    $guest->forceFill(['access_until' => now('Australia/Melbourne')->addDays(3)->toDateString()])->save();

    $this->actingAs($admin->user)
        ->get(route('admin.member', $guest->id))
        ->assertSeeInOrder(['Phone', 'Not given', 'Guest until', now('Australia/Melbourne')->addDays(3)->format('D j M Y')]);
});

test('clicking a card opens the details page', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Moderator);

    expect(route('admin.member', $admin->id, absolute: false))->toBe('/app/admin/members/'.$admin->id);

    $this->actingAs($admin->user)
        ->get(route('admin.members'))
        ->assertSee(route('admin.member', $admin->id));
});

test('members and guests cannot open the details page', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $amy = adminJoin($ensemble);

    $this->actingAs(adminJoin($ensemble, $role)->user)
        ->get(route('admin.member', $amy->id))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('people from another ensemble cannot be opened', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = adminJoin($ensemble, Role::Admin);
    $stranger = adminJoin(Ensemble::factory()->create());

    $this->actingAs($admin->user)
        ->get(route('admin.member', $stranger->id))
        ->assertNotFound();
});
