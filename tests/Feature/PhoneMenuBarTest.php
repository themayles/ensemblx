<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('on a phone the menu pills are thumb sized and drop their icons', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('inline-flex min-h-11 shrink-0', false)
        ->assertSee('hidden size-4 sm:block', false);
});

test('admins still see every section in the menu bar', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder([
            'data-test="nav-dashboard"',
            'data-test="nav-member-profile"',
            'data-test="nav-ensemble"',
            'data-test="nav-admin"',
        ], false);
});
