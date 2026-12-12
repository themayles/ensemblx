<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function homeQuotePerson(Ensemble $ensemble, Role $role = Role::Member, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

test('home shows no quote card when there are no quotes', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(homeQuotePerson($ensemble))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="home-quote"', false);
});

test('home shows a quote with who said it and the event, and no band name with only one band', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Concert Band', 'short_name' => 'BCB']);
    $event = Event::factory()->for($ensemble)->create(['title' => 'Christmas concert', 'date' => '2026-12-05']);
    Quote::factory()->for($ensemble)->create([
        'body' => 'Who moved my mute?',
        'said_by_name' => 'Sam Lee',
        'event_id' => $event->id,
    ]);

    $this->actingAs(homeQuotePerson($ensemble, Role::Guest))
        ->get(route('dashboard'))
        ->assertSee('data-test="home-quote"', false)
        ->assertSee('Who moved my mute?')
        ->assertSee('Sam Lee')
        ->assertSee('At Christmas concert, Sat 5 Dec 2026')
        ->assertDontSee('data-test="home-quote-ensemble"', false);
});

test('with more than one band, the band short name sits to the right of who said it', function () {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['short_name' => 'BCB']);
    homeQuotePerson($ensemble, user: $user);
    homeQuotePerson(Ensemble::factory()->create(), user: $user);
    Quote::factory()->for($ensemble)->create(['said_by_name' => 'Sam Lee']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="home-quote-speaker"', 'Sam Lee', 'data-test="home-quote-ensemble"', 'BCB'], false);
});

test('home sits the quote at the top of the left column, under the once a day greeting', function () {
    $ensemble = Ensemble::factory()->create();
    Quote::factory()->for($ensemble)->create(['body' => 'Top of the page']);

    $this->actingAs(homeQuotePerson($ensemble))
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="greeting"', 'data-test="home-left"', 'data-test="home-quote"', 'data-test="home-right"'], false);
});

test('home picks quotes from all your bands, and never from bands you are not in', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create(['short_name' => 'ONE']);
    $second = Ensemble::factory()->create(['short_name' => 'TWO']);
    homeQuotePerson($first, user: $user);
    homeQuotePerson($second, user: $user);
    Quote::factory()->for($first)->create(['body' => 'From the first band']);
    Quote::factory()->for($second)->create(['body' => 'From the second band']);
    Quote::factory()->create(['body' => 'From a stranger band']);

    $seen = [];
    for ($i = 0; $i < 40; $i++) {
        $html = $this->actingAs($user)->get(route('dashboard'))->getContent();
        expect($html)->not->toContain('From a stranger band');
        foreach (['From the first band', 'From the second band'] as $body) {
            if (str_contains($html, $body)) {
                $seen[$body] = true;
            }
        }
    }

    expect(array_keys($seen))->toEqualCanonicalizing(['From the first band', 'From the second band']);
});

test('a guest whose last day has passed sees no quotes from that band', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => Role::Guest, 'access_until' => now('Australia/Melbourne')->subWeek()->toDateString()]);
    Quote::factory()->for($ensemble)->create(['body' => 'Old news']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertDontSee('Old news');
});

test('the quote shows the band photo of the member who said it', function () {
    $ensemble = Ensemble::factory()->create();
    $sam = User::factory()->create(['first_name' => 'Sam', 'last_name' => 'Lee']);
    $ensemble->users()->attach($sam, ['role' => Role::Member, 'photo_path' => 'photos/sam.jpg']);
    $samMembership = Membership::where('user_id', $sam->id)->sole();
    Quote::factory()->for($ensemble)->create(['said_by_membership_id' => $samMembership->id, 'said_by_name' => 'Sam Lee']);

    $html = $this->actingAs(homeQuotePerson($ensemble))->get(route('dashboard'))->getContent();
    $card = str($html)->after('data-test="home-quote"')->before('</figure>')->toString();

    expect($card)->toContain('photos/sam.jpg')->toContain('data-test="member-photo"');
});

test('someone typed in by name gets their initials instead of a photo', function () {
    $ensemble = Ensemble::factory()->create();
    Quote::factory()->for($ensemble)->create(['said_by_name' => 'Pat Visitor']);

    $html = $this->actingAs(homeQuotePerson($ensemble))->get(route('dashboard'))->getContent();
    $card = str($html)->after('data-test="home-quote"')->before('</figure>')->toString();

    expect($card)->toContain('data-test="member-initials"')->toContain('PV');
});
