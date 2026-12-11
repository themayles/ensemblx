<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('on a phone the top bar hides the person\'s name next to their face', function () {
    $user = User::factory()->create(['first_name' => 'Ava', 'last_name' => 'Ryan']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('[&>span]:hidden sm:[&>span]:inline');
});

test('the full name is still in the account menu', function () {
    $user = User::factory()->create(['first_name' => 'Ava', 'last_name' => 'Ryan']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="account-menu-button"', 'Ava Ryan', 'Settings'], false);
});

test('on a phone a long ensemble name shortens instead of pushing the page wide', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band and Friends'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('max-w-32 min-w-0 truncate', false)
        ->assertSee('Seymour Marching Band and Friends');
});

test('on a phone the ensemble menu button shortens too', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band'])
        ->users()->attach($user, ['role' => Role::Admin]);
    Ensemble::factory()->create(['name' => 'Bayside Big Band'])
        ->users()->attach($user, ['role' => Role::Member]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="ensemble-menu-button"', false)
        ->assertSee('max-w-32 min-w-0', false);
});
