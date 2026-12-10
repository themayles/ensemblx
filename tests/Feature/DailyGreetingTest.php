<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('the greeting shows on the first visit of the day', function () {
    $user = User::factory()->create(['first_name' => 'Jamie']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Hi Jamie, welcome in.');
});

test('the greeting is hidden on later visits the same day', function () {
    $user = User::factory()->create(['first_name' => 'Jamie']);
    $this->travelTo(Carbon::parse('2026-12-10 09:00', 'Australia/Melbourne'));

    $this->actingAs($user)->get(route('dashboard'))->assertSee('Hi Jamie, welcome in.');

    $this->travelTo(Carbon::parse('2026-12-10 23:30', 'Australia/Melbourne'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Hi Jamie, welcome in.')
        ->assertDontSee('data-test="greeting"', false);
});

test('the greeting comes back the next day in Melbourne', function () {
    $user = User::factory()->create(['first_name' => 'Jamie']);
    $this->travelTo(Carbon::parse('2026-12-10 23:30', 'Australia/Melbourne'));

    $this->actingAs($user)->get(route('dashboard'))->assertSee('Hi Jamie, welcome in.');

    $this->travelTo(Carbon::parse('2026-12-11 00:15', 'Australia/Melbourne'));

    $this->get(route('dashboard'))->assertSee('Hi Jamie, welcome in.');
});

test('the greeting shows again after logging out and back in', function () {
    $user = User::factory()->create(['first_name' => 'Jamie']);

    $this->actingAs($user)->get(route('dashboard'))->assertSee('Hi Jamie, welcome in.');
    $this->get(route('dashboard'))->assertDontSee('Hi Jamie, welcome in.');

    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->get(route('dashboard'))->assertSee('Hi Jamie, welcome in.');
});
