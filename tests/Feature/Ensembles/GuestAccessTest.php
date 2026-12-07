<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function guestAccessMember(Ensemble $ensemble, SecLevel $seclevel, ?string $accessUntil = null): User
{
    $user = User::factory()->create();
    $ensemble->addMember($user, $seclevel, $accessUntil === null ? null : Carbon::parse($accessUntil));

    return $user;
}

function guestAccessMembership(Ensemble $ensemble, User $user): mixed
{
    return $ensemble->users()->find($user->id)?->membership;
}

function guestInviteForm(Ensemble $ensemble, SecLevel $seclevel): mixed
{
    return Livewire::test('pages::ensembles.admin.invite', ['ensemble' => $ensemble])
        ->set('name', 'Dep Player')
        ->set('email', 'dep@example.com')
        ->set('seclevel', (string) $seclevel->value);
}

// Invite form

test('the access until date is offered only when inviting a guest', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(guestAccessMember($ensemble, SecLevel::Admin));

    guestInviteForm($ensemble, SecLevel::Member)->assertDontSeeHtml('data-test="access-until-input"');
    guestInviteForm($ensemble, SecLevel::Guest)->assertSeeHtml('data-test="access-until-input"');
});

test('a guest invitation stores the access until date', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(guestAccessMember($ensemble, SecLevel::Admin));

    guestInviteForm($ensemble, SecLevel::Guest)
        ->set('accessUntil', now()->addDays(5)->toDateString())
        ->call('invite')
        ->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->access_until->toDateString())->toBe(now()->addDays(5)->toDateString());
});

test('the access until date is optional for a guest', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(guestAccessMember($ensemble, SecLevel::Admin));

    guestInviteForm($ensemble, SecLevel::Guest)->call('invite')->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->access_until)->toBeNull();
});

test('the access until date may be today but not in the past', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(guestAccessMember($ensemble, SecLevel::Admin));

    guestInviteForm($ensemble, SecLevel::Guest)
        ->set('accessUntil', now()->subDay()->toDateString())
        ->call('invite')
        ->assertHasErrors(['accessUntil']);

    guestInviteForm($ensemble, SecLevel::Guest)
        ->set('accessUntil', now()->toDateString())
        ->call('invite')
        ->assertHasNoErrors();
});

test('an access until date is dropped when the invitation is not for a guest', function () {
    $ensemble = Ensemble::factory()->create();
    $this->actingAs(guestAccessMember($ensemble, SecLevel::Admin));

    guestInviteForm($ensemble, SecLevel::Guest)
        ->set('accessUntil', now()->addDays(5)->toDateString())
        ->set('seclevel', (string) SecLevel::Member->value)
        ->call('invite')
        ->assertHasNoErrors();

    expect($ensemble->invitations()->sole()->access_until)->toBeNull();
});

// Accepting

test('accepting a guest invitation stores the access until date on the membership', function () {
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();
    Invitation::factory()->withToken('guest-token')->create([
        'ensemble_id' => $ensemble->id,
        'email' => $user->email,
        'seclevel' => SecLevel::Guest,
        'access_until' => now()->addDays(3)->toDateString(),
    ]);

    $this->actingAs($user);
    Livewire::test('pages::invitations.accept', ['token' => 'guest-token'])->call('join');

    expect(guestAccessMembership($ensemble, $user)->access_until->toDateString())->toBe(now()->addDays(3)->toDateString());
});

// Access

test('a guest keeps access through the last day and loses it the day after', function () {
    $ensemble = Ensemble::factory()->create();
    $guest = guestAccessMember($ensemble, SecLevel::Guest, '2026-12-12');

    $this->travelTo(Carbon::parse('2026-12-12 23:59:00'));
    expect($ensemble->activeSecLevelOf($guest))->toBe(SecLevel::Guest)
        ->and($guest->activeEnsembles()->pluck('ensembles.id')->all())->toBe([$ensemble->id])
        ->and(guestAccessMembership($ensemble, $guest)->hasAccess())->toBeTrue();

    $this->travelTo(Carbon::parse('2026-12-13 00:00:01'));
    expect($ensemble->activeSecLevelOf($guest))->toBeNull()
        ->and($guest->activeEnsembles()->count())->toBe(0)
        ->and($guest->currentEnsemble())->toBeNull()
        ->and(guestAccessMembership($ensemble, $guest)->hasAccess())->toBeFalse();
});

test('a guest past their date is shown as inactive and not counted', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = guestAccessMember($ensemble, SecLevel::Admin);
    guestAccessMember($ensemble, SecLevel::Guest, now()->addDay()->toDateString());
    guestAccessMember($ensemble, SecLevel::Guest, now()->subDay()->toDateString());

    expect(Livewire::actingAs($admin)->test('pages::ensembles.admin.index', ['ensemble' => $ensemble])->get('memberStats'))
        ->toBe(['Active members' => 1, 'Guests' => 1]);

    $this->actingAs($admin)->get(route('ensembles.admin.members', $ensemble))
        ->assertSee('Inactive');
});

// Daily command

test('the daily command makes guests past their date inactive', function () {
    $ensemble = Ensemble::factory()->create();
    $ended = guestAccessMember($ensemble, SecLevel::Guest, now()->subDay()->toDateString());
    $lastDay = guestAccessMember($ensemble, SecLevel::Guest, now()->toDateString());
    $open = guestAccessMember($ensemble, SecLevel::Guest);

    $this->artisan('guests:expire')->assertSuccessful();

    expect(guestAccessMembership($ensemble, $ended)->is_active)->toBeFalse()
        ->and(guestAccessMembership($ensemble, $ended)->access_until)->not->toBeNull()
        ->and(guestAccessMembership($ensemble, $lastDay)->is_active)->toBeTrue()
        ->and(guestAccessMembership($ensemble, $open)->is_active)->toBeTrue()
        ->and($ensemble->users()->count())->toBe(3);
});

test('the command is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'guests:expire'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *');
});

// Reactivating and promoting

test('reactivating a guest past their date clears the date and restores access', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = guestAccessMember($ensemble, SecLevel::Admin);
    $guest = guestAccessMember($ensemble, SecLevel::Guest, now()->subDay()->toDateString());
    $this->artisan('guests:expire');

    Livewire::actingAs($admin)
        ->test('pages::ensembles.admin.members', ['ensemble' => $ensemble])
        ->call('reactivate', $guest->id);

    $membership = guestAccessMembership($ensemble, $guest);
    expect($membership->is_active)->toBeTrue()
        ->and($membership->access_until)->toBeNull()
        ->and($ensemble->activeSecLevelOf($guest))->toBe(SecLevel::Guest);
});

test('reactivating a guest whose date is still ahead keeps the date', function () {
    $ensemble = Ensemble::factory()->create();
    $guest = guestAccessMember($ensemble, SecLevel::Guest, now()->addDays(2)->toDateString());
    $ensemble->setMemberActive($guest, false);

    $ensemble->setMemberActive($guest, true);

    expect(guestAccessMembership($ensemble, $guest)->access_until->toDateString())->toBe(now()->addDays(2)->toDateString());
});

test('promoting a guest clears their access until date', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $admin = guestAccessMember($ensemble, SecLevel::Admin);
    $guest = guestAccessMember($ensemble, SecLevel::Guest, now()->addDays(2)->toDateString());

    Livewire::actingAs($admin)
        ->test('pages::ensembles.admin.members', ['ensemble' => $ensemble])
        ->call('changeSecLevel', $guest->id, $seclevel->value);

    expect(guestAccessMembership($ensemble, $guest)->access_until)->toBeNull();
})->with([SecLevel::Member, SecLevel::Moderator, SecLevel::Admin]);

test('only guests keep an access until date when added', function () {
    $ensemble = Ensemble::factory()->create();
    $member = guestAccessMember($ensemble, SecLevel::Member, now()->addDay()->toDateString());

    expect(guestAccessMembership($ensemble, $member)->access_until)->toBeNull();
});

// Member page

test('the member page shows the access until date when there is one', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = guestAccessMember($ensemble, SecLevel::Admin);
    $guest = guestAccessMember($ensemble, SecLevel::Guest, '2027-01-15');
    $member = guestAccessMember($ensemble, SecLevel::Member);

    $this->actingAs($admin)->get(route('ensembles.admin.members.show', [$ensemble, $guest]))
        ->assertSeeInOrder(['Access until', 'Jan 15, 2027']);

    $this->actingAs($admin)->get(route('ensembles.admin.members.show', [$ensemble, $member]))
        ->assertDontSee('Access until');
});
