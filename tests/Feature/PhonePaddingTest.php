<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('on a phone pages and cards use less padding', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('ensemble.members'))
        ->assertOk()
        ->assertSee('bg-white px-4 py-6 sm:rounded-2xl sm:px-10 sm:py-12', false)
        ->assertSee('sm:rounded-2xl sm:border sm:border-zinc-200 sm:p-8', false)
        ->assertDontSee('bg-white p-8 shadow-sm', false);
});

test('member badges wrap under the name instead of running off the screen', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create(['name' => 'Seymour Marching Band'])
        ->users()->attach($user, ['role' => Role::Admin]);

    $this->actingAs($user)
        ->get(route('ensemble.members'))
        ->assertOk()
        ->assertSee('flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-zinc-200/70 py-3', false)
        ->assertSee('<span class="flex flex-wrap items-center gap-2" data-test="member-badges">', false);
});

test('the log in card uses less padding on a phone', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('bg-white p-5 shadow-sm sm:p-10', false);
});
