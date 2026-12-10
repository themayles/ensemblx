<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the top bar shows the ensemble name', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Northside Concert Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="current-ensemble"', false)
        ->assertSeeInOrder(['Northside Concert Band', 'data-test="account-menu-button"'], false);
});

test('the top bar shows the ensemble joined most recently', function () {
    $user = User::factory()->create();
    $this->travelTo(now()->subDay());
    Ensemble::factory()->create(['name' => 'Northside Concert Band'])
        ->users()->attach($user, ['role' => Role::Admin]);
    $this->travelBack();
    Ensemble::factory()->create(['name' => 'Bayside Big Band'])
        ->users()->attach($user, ['role' => Role::Member]);

    expect($user->currentEnsemble()->name)->toBe('Bayside Big Band');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('Bayside Big Band');
});

test('starting another ensemble makes it the one in the top bar', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Northside Concert Band'])
        ->users()->attach($user, ['role' => Role::Admin]);
    Ensemble::factory()->create(['name' => 'Bayside Big Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    expect($user->currentEnsemble()->name)->toBe('Bayside Big Band');
});

test('the top bar shows no ensemble name for someone with no ensemble', function () {
    $user = User::factory()->create();

    expect($user->currentEnsemble())->toBeNull();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="current-ensemble"', false);
});
