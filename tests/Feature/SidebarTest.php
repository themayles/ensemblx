<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the sidebar shows the ensemble name above the platform links', function () {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['name' => 'Sidebar Band']);
    $ensemble->addMember($user, SecLevel::Admin);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['Sidebar Band', 'Platform', 'Dashboard']);
});

test('every member sees the names of all their ensembles in the sidebar', function (SecLevel $seclevel) {
    $user = User::factory()->create();
    $ensemble = Ensemble::factory()->create(['name' => 'Every Member Band']);
    $ensemble->addMember($user, $seclevel);
    $other = Ensemble::factory()->create(['name' => 'Not Mine Band']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Every Member Band')
        ->assertDontSee('Not Mine Band');
})->with([
    'admin' => SecLevel::Admin,
    'moderator' => SecLevel::Moderator,
    'member' => SecLevel::Member,
    'guest' => SecLevel::Guest,
]);

test('the sidebar no longer links to the starter kit repository or documentation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertDontSee('https://github.com/laravel/livewire-starter-kit')
        ->assertDontSee('https://laravel.com/docs/starter-kits#livewire');
});
