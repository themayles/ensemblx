<?php

use App\Actions\Users\DeleteUser;
use App\Enums\Role;
use App\Exceptions\LastAdminException;
use App\Models\Ensemble;
use App\Models\User;
use App\Notifications\PromotedToAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

/**
 * Add a member who joined the ensemble at the given time.
 */
function joinAt(Ensemble $ensemble, Role $role, string $joinedAt, ?User $user = null): User
{
    $user ??= User::factory()->create();

    $ensemble->users()->attach($user, [
        'role' => $role->value,
        'created_at' => $joinedAt,
        'updated_at' => $joinedAt,
    ]);

    return $user;
}

function deleteAccountThroughSettings(User $user): void
{
    test()->actingAs($user);

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasNoErrors()
        ->assertRedirect('/');
}

function roleIn(Ensemble $ensemble, User $user): ?Role
{
    return $ensemble->users()->find($user->id)?->membership->role;
}

test('the longest standing member becomes admin when the last admin deletes their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $newer = joinAt($ensemble, Role::Member, '2023-01-01');
    $oldest = joinAt($ensemble, Role::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect($admin->fresh())->toBeNull()
        ->and($ensemble->fresh())->not->toBeNull()
        ->and(roleIn($ensemble, $oldest))->toBe(Role::Admin)
        ->and(roleIn($ensemble, $newer))->toBe(Role::Member);
});

test('a moderator can be promoted', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $moderator = joinAt($ensemble, Role::Moderator, '2022-01-01');
    joinAt($ensemble, Role::Member, '2023-01-01');

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $moderator))->toBe(Role::Admin);
});

test('guests are never promoted, even when they joined first', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $guest = joinAt($ensemble, Role::Guest, '2020-06-01');
    $member = joinAt($ensemble, Role::Member, '2024-01-01');

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $member))->toBe(Role::Admin)
        ->and(roleIn($ensemble, $guest))->toBe(Role::Guest);
});

test('members who joined at the same moment are separated by who registered first', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $first = User::factory()->create();
    $second = User::factory()->create();
    joinAt($ensemble, Role::Member, '2022-01-01', $second);
    joinAt($ensemble, Role::Member, '2022-01-01', $first);

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $first))->toBe(Role::Admin)
        ->and(roleIn($ensemble, $second))->toBe(Role::Member);
});

test('the promoted member is emailed', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Riverside Brass Band']);
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $member = joinAt($ensemble, Role::Member, '2021-01-01');
    $other = joinAt($ensemble, Role::Member, '2022-01-01');

    deleteAccountThroughSettings($admin);

    Notification::assertSentTo($member, PromotedToAdmin::class, function (PromotedToAdmin $notification) use ($ensemble, $member) {
        $mail = $notification->toMail($member);

        return $notification->ensemble->is($ensemble)
            && $mail->subject === 'You are now an admin of Riverside Brass Band';
    });
    Notification::assertNotSentTo($other, PromotedToAdmin::class);
});

test('the ensemble is deleted when the admin is its only member', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');

    deleteAccountThroughSettings($admin);

    expect($admin->fresh())->toBeNull()
        ->and($ensemble->fresh())->toBeNull();
    Notification::assertNothingSent();
});

test('the ensemble is deleted when only guests remain', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $guest = joinAt($ensemble, Role::Guest, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect($ensemble->fresh())->toBeNull()
        ->and($guest->fresh())->not->toBeNull()
        ->and($guest->ensembles()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('nobody is promoted when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $otherAdmin = joinAt($ensemble, Role::Admin, '2022-01-01');
    $member = joinAt($ensemble, Role::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $otherAdmin))->toBe(Role::Admin)
        ->and(roleIn($ensemble, $member))->toBe(Role::Member);
    Notification::assertNothingSent();
});

test('a non admin member can delete their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $member = joinAt($ensemble, Role::Member, '2021-01-01');

    deleteAccountThroughSettings($member);

    expect($member->fresh())->toBeNull()
        ->and(roleIn($ensemble, $admin))->toBe(Role::Admin);
});

test('each ensemble is handled on its own', function () {
    $admin = User::factory()->create();
    $handedOver = Ensemble::factory()->create();
    $deleted = Ensemble::factory()->create();
    joinAt($handedOver, Role::Admin, '2020-01-01', $admin);
    joinAt($deleted, Role::Admin, '2020-01-01', $admin);
    $member = joinAt($handedOver, Role::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect(roleIn($handedOver, $member))->toBe(Role::Admin)
        ->and($deleted->fresh())->toBeNull();
});

test('the confirmation warns which ensembles will be deleted', function () {
    $admin = User::factory()->create();
    $guestsOnly = Ensemble::factory()->create(['name' => 'Guests Only Ensemble']);
    $alone = Ensemble::factory()->create(['name' => 'Solo Ensemble']);
    $handedOver = Ensemble::factory()->create(['name' => 'Handed Over Ensemble']);
    joinAt($guestsOnly, Role::Admin, '2020-01-01', $admin);
    joinAt($alone, Role::Admin, '2020-01-01', $admin);
    joinAt($handedOver, Role::Admin, '2020-01-01', $admin);
    joinAt($guestsOnly, Role::Guest, '2021-01-01');
    joinAt($handedOver, Role::Member, '2021-01-01');

    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')
        ->assertSee('These ensembles will also be permanently deleted')
        ->assertSee('Guests Only Ensemble')
        ->assertSee('Solo Ensemble')
        ->assertDontSee('Handed Over Ensemble');
});

test('no ensemble warning is shown when nothing will be deleted', function () {
    $admin = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    joinAt($ensemble, Role::Admin, '2020-01-01', $admin);
    joinAt($ensemble, Role::Member, '2021-01-01');

    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')
        ->assertDontSee('These ensembles will also be permanently deleted');
});

test('the action reports which ensembles will be deleted', function () {
    $admin = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    joinAt($ensemble, Role::Admin, '2020-01-01', $admin);

    expect(app(DeleteUser::class)->ensemblesToBeDeleted($admin)->pluck('id')->all())
        ->toBe([$ensemble->id]);
});

test('the last admin of an ensemble cannot be deleted directly', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create()->addMember($user, Role::Admin);

    expect(fn () => $user->delete())->toThrow(LastAdminException::class);
    expect($user->fresh())->not->toBeNull();
});

test('an inactive member is never promoted', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $inactive = joinAt($ensemble, Role::Member, '2020-06-01');
    $active = joinAt($ensemble, Role::Member, '2022-01-01');
    $ensemble->setMemberActive($inactive, false);

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $active))->toBe(Role::Admin)
        ->and(roleIn($ensemble, $inactive))->toBe(Role::Member);
    Notification::assertNotSentTo($inactive, PromotedToAdmin::class);
});

test('an inactive admin does not count as another admin when the last active admin deletes their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $inactiveAdmin = joinAt($ensemble, Role::Admin, '2020-02-01');
    $member = joinAt($ensemble, Role::Member, '2021-01-01');
    $ensemble->setMemberActive($inactiveAdmin, false);

    deleteAccountThroughSettings($admin);

    expect(roleIn($ensemble, $member))->toBe(Role::Admin);
    Notification::assertSentTo($member, PromotedToAdmin::class);
});

test('the ensemble is deleted when only inactive people could take over', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, Role::Admin, '2020-01-01');
    $inactive = joinAt($ensemble, Role::Member, '2020-06-01');
    $ensemble->setMemberActive($inactive, false);

    deleteAccountThroughSettings($admin);

    expect($ensemble->fresh())->toBeNull()
        ->and($inactive->fresh())->not->toBeNull();
});
