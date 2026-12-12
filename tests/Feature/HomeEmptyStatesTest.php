<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function emptyStatePerson(Ensemble $ensemble, Role $role = Role::Member): User
{
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

// Events

test('with no events, home says events will show here', function () {
    $this->actingAs(emptyStatePerson(Ensemble::factory()->create()))
        ->get(route('dashboard'))
        ->assertSee('data-test="home-events-empty"', false)
        ->assertSee('Events will show here');
});

test('admins and moderators get an Add an event button, members and guests do not', function (Role $role, bool $sees) {
    $response = $this->actingAs(emptyStatePerson(Ensemble::factory()->create(), $role))
        ->get(route('dashboard'));

    $sees
        ? $response->assertSee('data-test="home-add-event"', false)->assertSee(route('events.create'))
        : $response->assertDontSee('data-test="home-add-event"', false);
})->with([
    'admin' => [Role::Admin, true],
    'moderator' => [Role::Moderator, true],
    'member' => [Role::Member, false],
    'guest' => [Role::Guest, false],
]);

// Quote

test('with no quotes, home invites members to add one, naming the band', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Brass']);

    $this->actingAs(emptyStatePerson($ensemble))
        ->get(route('dashboard'))
        ->assertSee('data-test="home-quote-empty"', false)
        ->assertSee('Heard someone from Bendigo Brass say something amusing and/or clever?')
        ->assertSee('Add it to the Quotes page')
        ->assertSee(route('ensemble.quotes'))
        ->assertSeeInOrder(['data-test="home-left"', 'data-test="home-quote-empty"', 'data-test="home-right"'], false);
});

test('guests, who cannot add quotes, are not invited to', function () {
    $this->actingAs(emptyStatePerson(Ensemble::factory()->create(), Role::Guest))
        ->get(route('dashboard'))
        ->assertDontSee('data-test="home-quote-empty"', false);
});

test('the quote invitation goes once there is a quote', function () {
    $ensemble = Ensemble::factory()->create();
    Quote::factory()->for($ensemble)->create();

    $this->actingAs(emptyStatePerson($ensemble))
        ->get(route('dashboard'))
        ->assertSee('data-test="home-quote"', false)
        ->assertDontSee('data-test="home-quote-empty"', false);
});
