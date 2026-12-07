<?php

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seclevelOf(Ensemble $ensemble, User $user): ?SecLevel
{
    return $ensemble->users()->find($user->id)?->membership->seclevel;
}

test('seclevels have the agreed values', function () {
    expect(SecLevel::Admin->value)->toBe(1)
        ->and(SecLevel::Moderator->value)->toBe(2)
        ->and(SecLevel::Member->value)->toBe(3)
        ->and(SecLevel::Guest->value)->toBe(5)
        ->and(SecLevel::cases())->toHaveCount(4);
});

test('a user can belong to an ensemble at a seclevel', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();

    $ensemble->addMember($user, SecLevel::Member);

    expect(seclevelOf($ensemble, $user))->toBe(SecLevel::Member)
        ->and($user->ensembles()->sole()->is($ensemble))->toBeTrue()
        ->and($user->ensembles()->sole()->membership->is_committee)->toBeFalse();
});

test('a user can hold different seclevels in different ensembles', function () {
    $user = User::factory()->create();
    $first = Ensemble::factory()->create();
    $second = Ensemble::factory()->create();

    $first->addMember($user, SecLevel::Admin);
    $second->addMember($user, SecLevel::Guest);

    expect(seclevelOf($first, $user))->toBe(SecLevel::Admin)
        ->and(seclevelOf($second, $user))->toBe(SecLevel::Guest);
});

test('the last admin cannot be removed from an ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, SecLevel::Admin);

    expect(fn () => $ensemble->removeMember($admin))->toThrow(LastAdminException::class);

    expect(seclevelOf($ensemble, $admin))->toBe(SecLevel::Admin);
});

test('the last admin cannot be demoted', function (SecLevel $lower) {
    $ensemble = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, SecLevel::Admin);

    expect(fn () => $ensemble->changeSecLevel($admin, $lower))->toThrow(LastAdminException::class);

    expect(seclevelOf($ensemble, $admin))->toBe(SecLevel::Admin);
})->with([SecLevel::Moderator, SecLevel::Member, SecLevel::Guest]);

test('an admin can be removed when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $ensemble->addMember($first, SecLevel::Admin);
    $ensemble->addMember($second, SecLevel::Admin);

    $ensemble->removeMember($first);

    expect(seclevelOf($ensemble, $first))->toBeNull()
        ->and(seclevelOf($ensemble, $second))->toBe(SecLevel::Admin);
});

test('an admin can be demoted when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $ensemble->addMember($first, SecLevel::Admin);
    $ensemble->addMember($second, SecLevel::Admin);

    $ensemble->changeSecLevel($first, SecLevel::Member);

    expect(seclevelOf($ensemble, $first))->toBe(SecLevel::Member)
        ->and(seclevelOf($ensemble, $second))->toBe(SecLevel::Admin);
});

test('admins in other ensembles do not count towards the minimum', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $admin = User::factory()->create();
    $ensemble->addMember($admin, SecLevel::Admin);
    $other->addMember(User::factory()->create(), SecLevel::Admin);

    expect(fn () => $ensemble->removeMember($admin))->toThrow(LastAdminException::class);
});

test('non admins can be removed and changed freely', function () {
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember(User::factory()->create(), SecLevel::Admin);
    $member = User::factory()->create();
    $ensemble->addMember($member, SecLevel::Member);

    $ensemble->changeSecLevel($member, SecLevel::Moderator);
    expect(seclevelOf($ensemble, $member))->toBe(SecLevel::Moderator);

    $ensemble->removeMember($member);
    expect(seclevelOf($ensemble, $member))->toBeNull();
});

test('a member can be promoted to admin', function () {
    $ensemble = Ensemble::factory()->create();
    $ensemble->addMember(User::factory()->create(), SecLevel::Admin);
    $member = User::factory()->create();
    $ensemble->addMember($member, SecLevel::Member);

    $ensemble->changeSecLevel($member, SecLevel::Admin);

    expect(seclevelOf($ensemble, $member))->toBe(SecLevel::Admin);
});
