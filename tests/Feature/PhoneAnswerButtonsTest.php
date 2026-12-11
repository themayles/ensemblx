<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function phoneAnswerSetup(): array
{
    $me = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['name' => 'Seymour Marching Band']);
    $ensemble->users()->attach($me, ['role' => Role::Member]);
    $membership = Membership::where('user_id', $me->id)->where('ensemble_id', $ensemble->id)->sole();

    $event = Event::factory()->for($ensemble)->create([
        'title' => 'Street parade',
        'date' => now('Australia/Melbourne')->addDays(3)->toDateString(),
    ]);
    $event->memberships()->attach($membership->id);

    return [$me, $event];
}

test('on a phone the yes and no buttons share the full width and are thumb sized', function () {
    [$me] = phoneAnswerSetup();

    $this->actingAs($me)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('grid grid-cols-2 gap-2 sm:flex', false)
        ->assertSee('min-h-11 w-full sm:min-h-0 sm:w-auto', false);
});

test('on an event card the buttons sit under the event details, across the whole card', function () {
    [$me] = phoneAnswerSetup();

    $this->actingAs($me)->get(route('events'))
        ->assertOk()
        ->assertSeeInOrder(['Street parade', 'data-test="card-answer"', 'data-test="answer-yes"', 'data-test="answer-no"'], false)
        ->assertSee('col-span-2 sm:col-span-1 sm:col-start-2', false);
});

test('the event page uses the same phone friendly buttons', function () {
    [$me, $event] = phoneAnswerSetup();

    $this->actingAs($me)->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('data-test="answer-buttons"', false)
        ->assertSee('min-h-11 w-full', false);
});
