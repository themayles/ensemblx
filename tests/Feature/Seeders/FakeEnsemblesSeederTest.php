<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Database\Seeders\FakeEnsemblesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it seeds a few ensembles with more members than ensembles', function () {
    $this->seed(FakeEnsemblesSeeder::class);

    $ensembles = Ensemble::count();

    expect($ensembles)->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(8)
        ->and(User::count())->toBeGreaterThan($ensembles);
});

test('every ensemble has an active admin', function () {
    $this->seed(FakeEnsemblesSeeder::class);

    Ensemble::all()->each(function (Ensemble $ensemble) {
        expect($ensemble->users()
            ->wherePivot('role', Role::Admin->value)
            ->wherePivot('is_active', true)
            ->exists())->toBeTrue();
    });
});

test('every seeded user belongs to at least one ensemble', function () {
    $this->seed(FakeEnsemblesSeeder::class);

    expect(User::doesntHave('ensembles')->count())->toBe(0);
});

test('seeded memberships only use known roles', function () {
    $this->seed(FakeEnsemblesSeeder::class);

    $roles = Ensemble::with('users')->get()
        ->flatMap(fn (Ensemble $ensemble) => $ensemble->users->map(fn (User $user) => $user->membership->role));

    expect($roles)->each->toBeInstanceOf(Role::class);
});

test('it leaves existing accounts untouched', function () {
    $existing = User::factory()->create();
    $existing->forceFill(['is_super_admin' => true])->save();
    $before = $existing->fresh()->toArray();

    $this->seed(FakeEnsemblesSeeder::class);

    expect($existing->fresh()->toArray())->toBe($before)
        ->and($existing->ensembles()->count())->toBe(0);
});

test('it can run more than once', function () {
    $this->seed(FakeEnsemblesSeeder::class);
    $this->seed(FakeEnsemblesSeeder::class);

    expect(Ensemble::count())->toBeGreaterThanOrEqual(6);
});

test('it seeds nothing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    app(FakeEnsemblesSeeder::class)->run();

    expect(Ensemble::count())->toBe(0)
        ->and(User::count())->toBe(0);
});
