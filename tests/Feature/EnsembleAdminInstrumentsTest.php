<?php

use App\Enums\Instrument;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble playing these instruments and return their membership.
 *
 * @param  list<Instrument>  $plays
 */
function playerJoin(Ensemble $ensemble, string $firstName, array $plays = [], ?Instrument $main = null, Role $role = Role::Member, ?string $other = null): Membership
{
    $user = User::factory()->create(['first_name' => $firstName, 'last_name' => 'Smith']);
    $ensemble->users()->attach($user, ['role' => $role]);

    $membership = Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
    $membership->forceFill(['primary_instrument' => $main, 'instrument_other' => $other])->save();

    foreach ($plays as $instrument) {
        $membership->instruments()->create(['instrument' => $instrument]);
    }

    return $membership;
}

test('the instruments page lives under /app/admin/members', function () {
    expect(route('admin.instruments', absolute: false))->toBe('/app/admin/members/instruments');
});

test('admins and moderators can open it', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(playerJoin($ensemble, 'Boss', role: $role)->user)
        ->get(route('admin.instruments'))
        ->assertOk()
        ->assertSee('data-test="subtab-admin.instruments"', false);
})->with([Role::Admin, Role::Moderator]);

test('members and guests cannot open it', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(playerJoin($ensemble, 'Pat', role: $role)->user)
        ->get(route('admin.instruments'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('the Members tab links to Everyone and Instruments', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(playerJoin($ensemble, 'Boss', role: Role::Admin)->user)
        ->get(route('admin.members'))
        ->assertSee(route('admin.instruments'))
        ->assertSeeInOrder(['Everyone', 'Instruments']);
});

test('each instrument lists everyone who plays it, in list order, with the main one marked', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = playerJoin($ensemble, 'Boss', role: Role::Admin);
    $zoe = playerJoin($ensemble, 'Zoe', [Instrument::Flute, Instrument::Clarinet], Instrument::Clarinet);
    playerJoin($ensemble, 'Amy', [Instrument::Clarinet], Instrument::Clarinet);
    playerJoin($ensemble, 'Ned');

    $this->actingAs($admin->user);

    $page = Livewire::test('pages::admin.instruments')
        ->assertSeeInOrder(['Flute', '1 person', 'Zoe Smith', 'Clarinet', '2 people', 'Amy Smith', 'Zoe Smith'])
        ->assertSee(route('ensemble.members.show', $zoe->id, absolute: false))
        ->assertDontSee('Ned Smith')
        ->assertDontSee('Tuba');

    expect(substr_count($page->html(), 'data-test="main-instrument"'))->toBe(2);
});

test('Other shows the person\'s own words', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = playerJoin($ensemble, 'Boss', role: Role::Admin);
    playerJoin($ensemble, 'Kit', [Instrument::Other], other: 'Theremin');

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.instruments')->assertSeeInOrder(['Other', 'Kit Smith', '(Theremin)']);
});

test('a friendly line shows when nobody has added an instrument', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(playerJoin($ensemble, 'Boss', role: Role::Admin)->user);

    Livewire::test('pages::admin.instruments')->assertSee('Nobody has added an instrument to their profile yet.');
});

test('people in other ensembles are not listed', function () {
    $mine = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $admin = playerJoin($mine, 'Boss', role: Role::Admin);
    playerJoin($other, 'Stranger', [Instrument::Tuba]);

    $this->actingAs($admin->user);

    Livewire::test('pages::admin.instruments')->assertDontSee('Stranger');
});
