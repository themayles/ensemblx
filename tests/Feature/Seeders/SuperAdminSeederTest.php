<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('app.super_admin', [
        'name' => 'Sam Owner',
        'email' => 'owner@example.com',
        'password' => 'secret-password',
        'ensemble' => 'Owner Big Band',
    ]);
});

test('it creates the super admin from the settings', function () {
    $this->seed(SuperAdminSeeder::class);

    $user = User::where('email', 'owner@example.com')->sole();

    expect($user->name)->toBe('Sam Owner')
        ->and($user->is_super_admin)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret-password', $user->password))->toBeTrue();
});

test('the super admin gets an ensemble of their own as admin', function () {
    $this->seed(SuperAdminSeeder::class);

    $user = User::where('email', 'owner@example.com')->sole();
    $ensemble = Ensemble::where('name', 'Owner Big Band')->sole();

    expect($ensemble->roleOf($user))->toBe(Role::Admin)
        ->and($user->currentEnsemble()?->is($ensemble))->toBeTrue();
});

test('running it again changes nothing', function () {
    $this->seed(SuperAdminSeeder::class);
    $this->seed(SuperAdminSeeder::class);

    expect(User::where('email', 'owner@example.com')->count())->toBe(1)
        ->and(Ensemble::count())->toBe(1);
});

test('an existing account keeps its password and is made super admin', function () {
    $user = User::factory()->create(['email' => 'owner@example.com', 'password' => 'my-own-password']);

    $this->seed(SuperAdminSeeder::class);

    $user->refresh();

    expect($user->is_super_admin)->toBeTrue()
        ->and(Hash::check('my-own-password', $user->password))->toBeTrue();
});

test('it seeds nothing without an email and password', function () {
    config()->set('app.super_admin.email', null);

    $this->seed(SuperAdminSeeder::class);

    expect(User::count())->toBe(0)
        ->and(Ensemble::count())->toBe(0);
});

test('it seeds nothing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    app()->call([app(SuperAdminSeeder::class), 'run']);

    expect(User::count())->toBe(0);
});
