<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function quotesPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function quotesMembership(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// Where quotes live

test('quotes live under /app in the Ensemble section', function () {
    expect(route('ensemble.quotes', absolute: false))->toBe('/app/ensemble/quotes')
        ->and(route('ensemble.quotes.create', absolute: false))->toBe('/app/ensemble/quotes/create');
});

test('the Ensemble section has a Quotes tab after Groups', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(quotesPerson($ensemble, Role::Guest))
        ->get(route('ensemble.members'))
        ->assertSeeInOrder(['Groups', 'Quotes'])
        ->assertSee('data-test="quotes-tab"', false);
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensemble.quotes'))->assertRedirect(route('login'));
    $this->get(route('ensemble.quotes.create'))->assertRedirect(route('login'));
});

// Seeing quotes

test('a friendly empty state shows when there are no quotes', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(quotesPerson($ensemble))
        ->get(route('ensemble.quotes'))
        ->assertOk()
        ->assertSee('No quotes yet.')
        ->assertSee('add it here so nobody forgets')
        ->assertSee('data-test="new-quote-button"', false);
});

test('everyone in the ensemble sees its quotes, newest first, guests included', function () {
    $ensemble = Ensemble::factory()->create();
    $old = Quote::factory()->for($ensemble)->create(['body' => 'Older line']);
    $old->forceFill(['created_at' => now()->subDay()])->save();
    $new = Quote::factory()->for($ensemble)->create(['body' => 'Newer line']);
    Quote::factory()->create(['body' => 'Another band line']);

    $this->actingAs(quotesPerson($ensemble, Role::Guest))
        ->get(route('ensemble.quotes'))
        ->assertOk()
        ->assertSeeInOrder(['Newer line', 'Older line'])
        ->assertDontSee('Another band line')
        ->assertDontSee('data-test="new-quote-button"', false);
});

test('guests see a friendly empty state without the add button', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(quotesPerson($ensemble, Role::Guest))
        ->get(route('ensemble.quotes'))
        ->assertSee('When a quote is added')
        ->assertDontSee('data-test="new-quote-button"', false);
});

test('a quote shows who said it and the event or date', function () {
    $ensemble = Ensemble::factory()->create();
    $sam = quotesPerson($ensemble, attributes: ['first_name' => 'Sam', 'last_name' => 'Lee']);
    $event = Event::factory()->for($ensemble)->create(['title' => 'Christmas concert', 'date' => '2026-12-05']);

    Quote::factory()->for($ensemble)->create([
        'body' => 'Who moved my mute?',
        'said_by_membership_id' => quotesMembership($sam, $ensemble)->id,
        'said_by_name' => 'Old name',
        'event_id' => $event->id,
    ]);
    Quote::factory()->for($ensemble)->create([
        'body' => 'Again, from the top.',
        'said_by_name' => 'The guest conductor',
        'said_on' => '2026-11-20',
    ]);

    $this->actingAs($sam)
        ->get(route('ensemble.quotes'))
        ->assertSee('Sam Lee')
        ->assertDontSee('Old name')
        ->assertSee('At Christmas concert, Sat 5 Dec 2026')
        ->assertSee('The guest conductor')
        ->assertSee('Fri 20 Nov 2026');
});

test('the name typed in stays when the member who said it leaves', function () {
    $ensemble = Ensemble::factory()->create();
    $sam = quotesPerson($ensemble, attributes: ['first_name' => 'Sam', 'last_name' => 'Lee']);
    $quote = Quote::factory()->for($ensemble)->create([
        'said_by_membership_id' => quotesMembership($sam, $ensemble)->id,
        'said_by_name' => 'Sam Lee',
    ]);

    quotesMembership($sam, $ensemble)->delete();

    expect($quote->fresh()->said_by_membership_id)->toBeNull()
        ->and($quote->fresh()->speakerName())->toBe('Sam Lee');
});

// Adding quotes

test('members, moderators and admins can add a quote said by a member', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $user = quotesPerson($ensemble, $role);
    $sam = quotesPerson($ensemble, attributes: ['first_name' => 'Sam', 'last_name' => 'Lee']);
    $samMembership = quotesMembership($sam, $ensemble);

    $this->actingAs($user)->get(route('ensemble.quotes.create'))->assertOk();

    Livewire::test('pages::ensemble.quotes.create')
        ->set('body', '  I only play the right notes.  ')
        ->set('said_by', (string) $samMembership->id)
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('ensemble.quotes'));

    $quote = Quote::sole();
    expect($quote->ensemble_id)->toBe($ensemble->id)
        ->and($quote->body)->toBe('I only play the right notes.')
        ->and($quote->said_by_membership_id)->toBe($samMembership->id)
        ->and($quote->said_by_name)->toBe('Sam Lee')
        ->and($quote->created_by)->toBe($user->id)
        ->and($quote->event_id)->toBeNull()
        ->and($quote->said_on)->toBeNull();

    $activity = Activity::where('log_name', 'quotes')->sole();
    expect($activity->event)->toBe('created')
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->subject_id)->toBe($quote->id);
})->with([Role::Admin, Role::Moderator, Role::Member]);

test('guests cannot add quotes', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(quotesPerson($ensemble, Role::Guest))
        ->get(route('ensemble.quotes.create'))
        ->assertForbidden();
});

test('a quote can be said by someone outside the app, with a date', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(quotesPerson($ensemble));

    Livewire::test('pages::ensemble.quotes.create')
        ->set('body', 'Play it like you mean it.')
        ->set('said_by', 'other')
        ->set('said_by_name', 'The guest conductor')
        ->set('said_on', now('Australia/Melbourne')->subDays(3)->toDateString())
        ->call('create')
        ->assertHasNoErrors();

    $quote = Quote::sole();
    expect($quote->said_by_membership_id)->toBeNull()
        ->and($quote->said_by_name)->toBe('The guest conductor')
        ->and($quote->said_on->toDateString())->toBe(now('Australia/Melbourne')->subDays(3)->toDateString());
});

test('a quote can be tied to a past event the person can see', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(quotesPerson($ensemble, Role::Admin));
    $past = Event::factory()->for($ensemble)->create(['title' => 'Spring concert', 'date' => now('Australia/Melbourne')->subWeek()->toDateString()]);
    $future = Event::factory()->for($ensemble)->create(['title' => 'Summer concert', 'date' => now('Australia/Melbourne')->addWeek()->toDateString()]);
    $otherBand = Event::factory()->create(['date' => now('Australia/Melbourne')->subWeek()->toDateString()]);

    Livewire::test('pages::ensemble.quotes.create')
        ->assertSee('Spring concert')
        ->assertDontSee('Summer concert')
        ->set('body', 'Where is the car park?')
        ->set('said_by', 'other')
        ->set('said_by_name', 'A friendly stranger')
        ->set('event_id', (string) $future->id)
        ->call('create')
        ->assertHasErrors(['event_id'])
        ->set('event_id', (string) $otherBand->id)
        ->call('create')
        ->assertHasErrors(['event_id'])
        ->set('event_id', (string) $past->id)
        ->set('said_on', '2026-01-01')
        ->call('create')
        ->assertHasNoErrors();

    $quote = Quote::sole();
    expect($quote->event_id)->toBe($past->id)
        ->and($quote->said_on)->toBeNull()
        ->and($quote->day()->toDateString())->toBe($past->date->toDateString());
});

test('members only pick from events that are for them', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(quotesPerson($ensemble));
    Event::factory()->for($ensemble)->create(['title' => 'Committee meeting', 'date' => now('Australia/Melbourne')->subWeek()->toDateString()]);

    Livewire::test('pages::ensemble.quotes.create')->assertDontSee('Committee meeting');
});

test('a quote needs words, who said it, and a name for someone else', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(quotesPerson($ensemble));
    $otherEnsemble = Ensemble::factory()->create();
    $strangerMembership = quotesMembership(quotesPerson($otherEnsemble), $otherEnsemble);

    Livewire::test('pages::ensemble.quotes.create')
        ->call('create')
        ->assertHasErrors(['body' => 'required', 'said_by' => 'required'])
        ->set('body', str_repeat('a', 1001))
        ->set('said_by', 'other')
        ->call('create')
        ->assertHasErrors(['body' => 'max', 'said_by_name' => 'required_if'])
        ->set('said_by', (string) $strangerMembership->id)
        ->call('create')
        ->assertHasErrors(['said_by'])
        ->set('said_by', 'other')
        ->set('said_by_name', 'Someone')
        ->set('body', 'Fine')
        ->set('said_on', now('Australia/Melbourne')->addDays(2)->toDateString())
        ->call('create')
        ->assertHasErrors(['said_on']);

    expect(Quote::count())->toBe(0);
});

// Removing quotes

test('admins, the person quoted and the person who added it can remove a quote', function (string $who) {
    $ensemble = Ensemble::factory()->create();
    $adder = quotesPerson($ensemble);
    $said = quotesPerson($ensemble);
    $admin = quotesPerson($ensemble, Role::Admin);

    $quote = Quote::factory()->for($ensemble)->create([
        'said_by_membership_id' => quotesMembership($said, $ensemble)->id,
        'body' => 'Delete me please',
    ]);
    $quote->forceFill(['created_by' => $adder->id])->save();

    $user = ['adder' => $adder, 'said' => $said, 'admin' => $admin][$who];
    $this->actingAs($user)
        ->get(route('ensemble.quotes'))
        ->assertSee('data-test="remove-quote-button"', false);

    Livewire::test('pages::ensemble.quotes.index')->call('delete', $quote->id);

    expect(Quote::count())->toBe(0);
    $activity = Activity::where('log_name', 'quotes')->where('event', 'deleted')->sole();
    expect($activity->causer_id)->toBe($user->id)
        ->and($activity->properties['body'])->toBe('Delete me please');
})->with(['adder', 'said', 'admin']);

test('other members, moderators and guests cannot remove a quote', function (Role $role) {
    $ensemble = Ensemble::factory()->create();
    $quote = Quote::factory()->for($ensemble)->create();

    $this->actingAs(quotesPerson($ensemble, $role))
        ->get(route('ensemble.quotes'))
        ->assertDontSee('data-test="remove-quote-button"', false);

    Livewire::test('pages::ensemble.quotes.index')
        ->call('delete', $quote->id)
        ->assertForbidden();

    expect(Quote::count())->toBe(1);
})->with([Role::Moderator, Role::Member, Role::Guest]);

test('a quote from another ensemble cannot be removed', function () {
    $ensemble = Ensemble::factory()->create();
    $theirs = Quote::factory()->create();

    $this->actingAs(quotesPerson($ensemble, Role::Admin));

    Livewire::test('pages::ensemble.quotes.index')
        ->call('delete', $theirs->id)
        ->assertNotFound();

    expect(Quote::count())->toBe(1);
});
