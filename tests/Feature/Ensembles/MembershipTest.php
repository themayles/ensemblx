<?php

use App\Enums\Role;
use App\Exceptions\LastAdminException;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function roleOf(Ensemble $ensemble, User $user): ?Role
{
    return $ensemble->users()->find($user->id)?->membership->role;
}

test('roles have the agreed values', function () {
    expect(Role::Admin->value)->toBe('admin')
        ->and(Role::Moderator->value)->toBe('moderator')
        ->and(Role::Member->value)->toBe('member')
        ->and(Role::Guest->value)->toBe('guest')
        ->and(Role::cases())->toHaveCount(4);
});

test('a user can belong to an ensemble with a role', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();

    $ensemble->addMember($user, Role::Member);

    expect(roleOf($ensemble, $user))->toBe(Role::Member)
        ->and($user->ensembles()->sole()->is($ensemble))->toBeTrue()
        ->and($user->ensembles()->sole()->membership->is_committee)->toBeFalse();
});

test('a user can hold different roles in different ensembles', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();

    $first->addMember($user, Role::Admin);
    $second->addMember($user, Role::Guest);

    expect(roleOf($first, $user))->toBe(Role::Admin)
        ->and(roleOf($second, $user))->toBe(Role::Guest);
});

test('the last admin cannot be removed from an ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, Role::Admin);

    expect(fn () => $ensemble->removeMember($admin))->toThrow(LastAdminException::class);

    expect(roleOf($ensemble, $admin))->toBe(Role::Admin);
});

test('the last admin cannot be demoted', function (Role $lower) {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, Role::Admin);

    expect(fn () => $ensemble->changeRole($admin, $lower))->toThrow(LastAdminException::class);

    expect(roleOf($ensemble, $admin))->toBe(Role::Admin);
})->with([Role::Moderator, Role::Member, Role::Guest]);

test('an admin can be removed when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $ensemble->addMember($first, Role::Admin);
    $ensemble->addMember($second, Role::Admin);

    $ensemble->removeMember($first);

    expect(roleOf($ensemble, $first))->toBeNull()
        ->and(roleOf($ensemble, $second))->toBe(Role::Admin);
});

test('an admin can be demoted when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $ensemble->addMember($first, Role::Admin);
    $ensemble->addMember($second, Role::Admin);

    $ensemble->changeRole($first, Role::Member);

    expect(roleOf($ensemble, $first))->toBe(Role::Member)
        ->and(roleOf($ensemble, $second))->toBe(Role::Admin);
});

test('admins in other ensembles do not count towards the minimum', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, Role::Admin);
    $other->addMember(User::factory()->create(), Role::Admin);

    expect(fn () => $ensemble->removeMember($admin))->toThrow(LastAdminException::class);
});

test('non admins can be removed and changed freely', function () {
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember(User::factory()->create(), Role::Admin);
    $member = User::factory()->create();
    $ensemble->addMember($member, Role::Member);

    $ensemble->changeRole($member, Role::Moderator);
    expect(roleOf($ensemble, $member))->toBe(Role::Moderator);

    $ensemble->removeMember($member);
    expect(roleOf($ensemble, $member))->toBeNull();
});

test('a member can be promoted to admin', function () {
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember(User::factory()->create(), Role::Admin);
    $member = User::factory()->create();
    $ensemble->addMember($member, Role::Member);

    $ensemble->changeRole($member, Role::Admin);

    expect(roleOf($ensemble, $member))->toBe(Role::Admin);
});
