<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

test('users are not super admins by default', function () {
    expect(User::factory()->create()->fresh()->is_super_admin)->toBeFalse();
});

test('super admin cannot be mass assigned', function () {
    $user = User::factory()->create();

    $user->update(['is_super_admin' => true]);

    expect($user->fresh()->is_super_admin)->toBeFalse();
});

test('a super admin passes every gate', function () {
    Gate::define('some-ability', fn () => false);

    $user = User::factory()->create();
    $user->forceFill(['is_super_admin' => true])->save();

    expect(Gate::forUser($user)->allows('some-ability'))->toBeTrue();
});

test('a normal user is still bound by gates', function () {
    Gate::define('some-ability', fn () => false);

    expect(Gate::forUser(User::factory()->create())->allows('some-ability'))->toBeFalse();
});
