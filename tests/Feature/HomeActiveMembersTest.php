<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Support\ActiveMembers;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function activeJoin(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): Membership
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

function activeNames(User $user): array
{
    return ActiveMembers::for($user)->pluck('name')->all();
}

// Last seen

test('using the app remembers roughly when you were last seen', function () {
    $user = User::factory()->create();

    expect($user->last_seen_at)->toBeNull();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    expect($user->fresh()->last_seen_at)->not->toBeNull();
});

test('last seen is written at most every five minutes and does not touch updated_at', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'));
    $first = $user->fresh()->last_seen_at;
    $updatedAt = $user->fresh()->updated_at;

    $this->travel(4)->minutes();
    $this->actingAs($user->fresh())->get(route('dashboard'));
    expect($user->fresh()->last_seen_at->equalTo($first))->toBeTrue();

    $this->travel(2)->minutes();
    $this->actingAs($user->fresh())->get(route('dashboard'));
    expect($user->fresh()->last_seen_at->gt($first))->toBeTrue()
        ->and($user->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

test('a super admin signed in as someone does not make them look active', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => User::factory()->create()->id])
        ->get(route('dashboard'));

    expect($user->fresh()->last_seen_at)->toBeNull();
});

// Faces on Home

test('home shows faces of people from your bands active in the last 24 hours', function () {
    $band = Ensemble::factory()->create();
    $me = activeJoin($band);
    activeJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee', 'last_seen_at' => now()->subHours(2)]);
    activeJoin($band, Role::Member, ['first_name' => 'Old', 'last_name' => 'Timer', 'last_seen_at' => now()->subHours(25)]);
    activeJoin($band, Role::Member, ['first_name' => 'Never', 'last_name' => 'Seen']);
    activeJoin(Ensemble::factory()->create(), Role::Member, ['first_name' => 'Stranger', 'last_name' => 'Danger', 'last_seen_at' => now()]);

    expect(activeNames($me->user))->toBe(['Sam Lee']);

    $response = $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="home-left"', 'data-test="home-active"', 'data-test="home-right"'], false)
        ->assertSee('Active in the last 24 hours');

    // Only the faces card: people joining also show under Recent activity.
    $faces = str($response->getContent())->after('data-test="home-active"')->before('data-test="home-right"')->toString();

    expect($faces)->toContain('Sam Lee')
        ->not->toContain('Old Timer')
        ->not->toContain('Never Seen')
        ->not->toContain('Stranger Danger');
});

test('you are not shown to yourself, and nobody is shown twice', function () {
    $brass = Ensemble::factory()->create();
    $choir = Ensemble::factory()->create();
    $me = activeJoin($brass);
    $me->user->ensembles()->attach($choir, ['role' => Role::Member]);
    $me->user->forceFill(['last_seen_at' => now()])->save();

    $sam = activeJoin($brass, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee', 'last_seen_at' => now()]);
    $sam->user->ensembles()->attach($choir, ['role' => Role::Member]);

    expect(activeNames($me->user))->toBe(['Sam Lee']);
});

test('most recently seen comes first', function () {
    $band = Ensemble::factory()->create();
    $me = activeJoin($band);
    activeJoin($band, Role::Member, ['first_name' => 'Earlier', 'last_name' => 'Bird', 'last_seen_at' => now()->subHours(5)]);
    activeJoin($band, Role::Member, ['first_name' => 'Just', 'last_name' => 'Now', 'last_seen_at' => now()->subMinutes(3)]);

    expect(activeNames($me->user))->toBe(['Just Now', 'Earlier Bird']);
});

test('guests whose access ended are not shown', function () {
    $band = Ensemble::factory()->create();
    $me = activeJoin($band);
    $guest = activeJoin($band, Role::Guest, ['first_name' => 'Gus', 'last_name' => 'Guest', 'last_seen_at' => now()]);
    $guest->forceFill(['access_until' => now()->subDays(2)->toDateString()])->save();

    expect(activeNames($me->user))->toBe([]);
});

test('no times are shown, just faces and names', function () {
    $band = Ensemble::factory()->create();
    $me = activeJoin($band);
    activeJoin($band, Role::Member, ['first_name' => 'Sam', 'last_name' => 'Lee', 'last_seen_at' => now()->subHours(2)]);

    expect(ActiveMembers::for($me->user)->first())->toHaveKeys(['name', 'photo'])->not->toHaveKey('seen');
});

test('a friendly line shows when nobody else has been in', function () {
    $me = activeJoin(Ensemble::factory()->create());

    $this->actingAs($me->user)
        ->get(route('dashboard'))
        ->assertSee('data-test="home-active-empty"', false);
});
