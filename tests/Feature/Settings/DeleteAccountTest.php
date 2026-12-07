<?php

use App\Actions\Users\DeleteUser;
use App\Enums\SecLevel;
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
function joinAt(Ensemble $ensemble, SecLevel $seclevel, string $joinedAt, ?User $user = null): User
{
    $user ??= User::factory()->create();

    $ensemble->users()->attach($user, [
        'seclevel' => $seclevel->value,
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

function seclevelIn(Ensemble $ensemble, User $user): ?SecLevel
{
    return $ensemble->users()->find($user->id)?->membership->seclevel;
}

test('the longest standing member becomes admin when the last admin deletes their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $newer = joinAt($ensemble, SecLevel::Member, '2023-01-01');
    $oldest = joinAt($ensemble, SecLevel::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect($admin->fresh())->toBeNull()
        ->and($ensemble->fresh())->not->toBeNull()
        ->and(seclevelIn($ensemble, $oldest))->toBe(SecLevel::Admin)
        ->and(seclevelIn($ensemble, $newer))->toBe(SecLevel::Member);
});

test('a moderator can be promoted', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $moderator = joinAt($ensemble, SecLevel::Moderator, '2022-01-01');
    joinAt($ensemble, SecLevel::Member, '2023-01-01');

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $moderator))->toBe(SecLevel::Admin);
});

test('guests are never promoted, even when they joined first', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $guest = joinAt($ensemble, SecLevel::Guest, '2020-06-01');
    $member = joinAt($ensemble, SecLevel::Member, '2024-01-01');

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $member))->toBe(SecLevel::Admin)
        ->and(seclevelIn($ensemble, $guest))->toBe(SecLevel::Guest);
});

test('members who joined at the same moment are separated by who registered first', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $first = User::factory()->create();
    $second = User::factory()->create();
    joinAt($ensemble, SecLevel::Member, '2022-01-01', $second);
    joinAt($ensemble, SecLevel::Member, '2022-01-01', $first);

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $first))->toBe(SecLevel::Admin)
        ->and(seclevelIn($ensemble, $second))->toBe(SecLevel::Member);
});

test('the promoted member is emailed', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Riverside Brass Band']);
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $member = joinAt($ensemble, SecLevel::Member, '2021-01-01');
    $other = joinAt($ensemble, SecLevel::Member, '2022-01-01');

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
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');

    deleteAccountThroughSettings($admin);

    expect($admin->fresh())->toBeNull()
        ->and($ensemble->fresh())->toBeNull();
    Notification::assertNothingSent();
});

test('the ensemble is deleted when only guests remain', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $guest = joinAt($ensemble, SecLevel::Guest, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect($ensemble->fresh())->toBeNull()
        ->and($guest->fresh())->not->toBeNull()
        ->and($guest->ensembles()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('nobody is promoted when another admin remains', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $otherAdmin = joinAt($ensemble, SecLevel::Admin, '2022-01-01');
    $member = joinAt($ensemble, SecLevel::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $otherAdmin))->toBe(SecLevel::Admin)
        ->and(seclevelIn($ensemble, $member))->toBe(SecLevel::Member);
    Notification::assertNothingSent();
});

test('a non admin member can delete their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $member = joinAt($ensemble, SecLevel::Member, '2021-01-01');

    deleteAccountThroughSettings($member);

    expect($member->fresh())->toBeNull()
        ->and(seclevelIn($ensemble, $admin))->toBe(SecLevel::Admin);
});

test('each ensemble is handled on its own', function () {
    $admin = User::factory()->create();
    $handedOver = Ensemble::factory()->create();
    $deleted = Ensemble::factory()->create();
    joinAt($handedOver, SecLevel::Admin, '2020-01-01', $admin);
    joinAt($deleted, SecLevel::Admin, '2020-01-01', $admin);
    $member = joinAt($handedOver, SecLevel::Member, '2021-01-01');

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($handedOver, $member))->toBe(SecLevel::Admin)
        ->and($deleted->fresh())->toBeNull();
});

test('the confirmation warns which ensembles will be deleted', function () {
    $admin = User::factory()->create();
    $guestsOnly = Ensemble::factory()->create(['name' => 'Guests Only Ensemble']);
    $alone = Ensemble::factory()->create(['name' => 'Solo Ensemble']);
    $handedOver = Ensemble::factory()->create(['name' => 'Handed Over Ensemble']);
    joinAt($guestsOnly, SecLevel::Admin, '2020-01-01', $admin);
    joinAt($alone, SecLevel::Admin, '2020-01-01', $admin);
    joinAt($handedOver, SecLevel::Admin, '2020-01-01', $admin);
    joinAt($guestsOnly, SecLevel::Guest, '2021-01-01');
    joinAt($handedOver, SecLevel::Member, '2021-01-01');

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
    joinAt($ensemble, SecLevel::Admin, '2020-01-01', $admin);
    joinAt($ensemble, SecLevel::Member, '2021-01-01');

    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')
        ->assertDontSee('These ensembles will also be permanently deleted');
});

test('the action reports which ensembles will be deleted', function () {
    $admin = User::factory()->create();
    $ensemble = Ensemble::factory()->create();
    joinAt($ensemble, SecLevel::Admin, '2020-01-01', $admin);

    expect(app(DeleteUser::class)->ensemblesToBeDeleted($admin)->pluck('id')->all())
        ->toBe([$ensemble->id]);
});

test('the last admin of an ensemble cannot be deleted directly', function () {
    $user = User::factory()->create();
    Ensemble::factory()->create()->addMember($user, SecLevel::Admin);

    expect(fn () => $user->delete())->toThrow(LastAdminException::class);
    expect($user->fresh())->not->toBeNull();
});

test('an inactive member is never promoted', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $inactive = joinAt($ensemble, SecLevel::Member, '2020-06-01');
    $active = joinAt($ensemble, SecLevel::Member, '2022-01-01');
    $ensemble->setMemberActive($inactive, false);

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $active))->toBe(SecLevel::Admin)
        ->and(seclevelIn($ensemble, $inactive))->toBe(SecLevel::Member);
    Notification::assertNotSentTo($inactive, PromotedToAdmin::class);
});

test('an inactive admin does not count as another admin when the last active admin deletes their account', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $inactiveAdmin = joinAt($ensemble, SecLevel::Admin, '2020-02-01');
    $member = joinAt($ensemble, SecLevel::Member, '2021-01-01');
    $ensemble->setMemberActive($inactiveAdmin, false);

    deleteAccountThroughSettings($admin);

    expect(seclevelIn($ensemble, $member))->toBe(SecLevel::Admin);
    Notification::assertSentTo($member, PromotedToAdmin::class);
});

test('the ensemble is deleted when only inactive people could take over', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = joinAt($ensemble, SecLevel::Admin, '2020-01-01');
    $inactive = joinAt($ensemble, SecLevel::Member, '2020-06-01');
    $ensemble->setMemberActive($inactive, false);

    deleteAccountThroughSettings($admin);

    expect($ensemble->fresh())->toBeNull()
        ->and($inactive->fresh())->not->toBeNull();
});
