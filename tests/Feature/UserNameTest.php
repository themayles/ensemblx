<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a full name is built from first and last name', function () {
    $user = User::factory()->make(['first_name' => 'Jo', 'last_name' => 'Citizen']);

    expect($user->name)->toBe('Jo Citizen')
        ->and($user->initials())->toBe('JC');
});

test('the home page greets people by their first name', function () {
    $user = User::factory()->create(['first_name' => 'Mary Anne', 'last_name' => 'Smith']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('Hi Mary Anne, welcome in.');
});
