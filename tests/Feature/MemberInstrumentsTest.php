<?php

use App\Enums\Instrument;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function instrumentsMembership(User $user, Ensemble $ensemble, Role $role = Role::Member): Membership
{
    $ensemble->users()->attach($user, ['role' => $role]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

/**
 * @param  list<Instrument>  $instruments
 */
function givePlays(Membership $membership, array $instruments, ?Instrument $primary = null, ?string $other = null): void
{
    foreach ($instruments as $instrument) {
        $membership->instruments()->create(['instrument' => $instrument]);
    }

    $membership->update(['primary_instrument' => $primary ?? $instruments[0] ?? null, 'instrument_other' => $other]);
}

/**
 * @return list<string>
 */
function playsOf(Membership $membership): array
{
    return $membership->fresh()->instruments->map(fn ($row) => $row->instrument->value)->sort()->values()->all();
}

test('the instrument list is Richard\'s list, in his order, ending with Other', function () {
    $labels = array_map(fn (Instrument $i) => $i->label(), Instrument::cases());

    expect($labels)->toHaveCount(48)
        ->and($labels[0])->toBe('Piccolo')
        ->and($labels)->toContain('E♭ Clarinet', 'Guitar (Lead)', 'Voice / Vocals')
        ->and(end($labels))->toBe('Other');
});

test('the edit form lists every instrument', function () {
    $user = User::factory()->create();
    instrumentsMembership($user, Ensemble::factory()->create());

    $response = $this->actingAs($user)->get(route('member-profile.edit'))->assertOk();

    foreach (Instrument::cases() as $instrument) {
        $response->assertSee($instrument->label());
    }
});

test('you can pick the instruments you play and a main one', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['trumpet', 'cornet', 'flugelhorn'])
        ->set('primary_instrument', 'cornet')
        ->call('save')
        ->assertHasNoErrors();

    expect(playsOf($membership))->toBe(['cornet', 'flugelhorn', 'trumpet'])
        ->and($membership->fresh()->primary_instrument)->toBe(Instrument::Cornet);
});

test('with one instrument, that is the main one', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('instruments', ['tuba'])->call('save')->assertHasNoErrors();

    expect($membership->fresh()->primary_instrument)->toBe(Instrument::Tuba);
});

test('the main instrument falls back to one they play', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['viola', 'violin'])
        ->set('primary_instrument', 'cello')
        ->call('save')
        ->assertHasNoErrors();

    expect($membership->fresh()->primary_instrument)->toBe(Instrument::Violin);
});

test('unticking everything clears the instruments and the main one', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($membership, [Instrument::Flute, Instrument::Piccolo]);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->assertSet('instruments', ['flute', 'piccolo'])
        ->assertSet('primary_instrument', 'flute')
        ->set('instruments', [])
        ->call('save')
        ->assertHasNoErrors();

    expect(playsOf($membership))->toBe([])
        ->and($membership->fresh()->primary_instrument)->toBeNull();
});

test('only instruments from the list are accepted', function () {
    $user = User::factory()->create();
    instrumentsMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['kazoo'])
        ->call('save')
        ->assertHasErrors('instruments.0');
});

test('Other asks what the instrument is', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['other'])
        ->assertSee('data-test="instrument-other"', false)
        ->call('save')
        ->assertHasErrors('instrument_other')
        ->set('instrument_other', 'Bagpipes')
        ->call('save')
        ->assertHasNoErrors();

    expect($membership->fresh())
        ->primary_instrument->toBe(Instrument::Other)
        ->instrument_other->toBe('Bagpipes');
});

test('the other instrument is forgotten when Other is unticked', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($membership, [Instrument::Other, Instrument::Tuba], Instrument::Other, 'Bagpipes');

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('instruments', ['tuba'])->call('save')->assertHasNoErrors();

    expect($membership->fresh()->instrument_other)->toBeNull();
});

test('the main instrument shows as a pill on the Members page, before the role', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    instrumentsMembership($viewer, $ensemble);
    $player = instrumentsMembership(User::factory()->create(), $ensemble, Role::Moderator);
    givePlays($player, [Instrument::Trombone, Instrument::Euphonium], Instrument::Euphonium);

    $page = $this->actingAs($viewer)->get(route('ensemble.members'));

    $page->assertSeeInOrder(['data-test="instrument-badge"', 'Euphonium', 'Moderator'], false)
        ->assertDontSee('Trombone');
});

test('the pill shows the person\'s own words for Other', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    instrumentsMembership($viewer, $ensemble);
    givePlays(instrumentsMembership(User::factory()->create(), $ensemble), [Instrument::Other], Instrument::Other, 'Bagpipes');

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertSee('Bagpipes');
});

test('no instrument, no pill', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    instrumentsMembership($viewer, $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members'))
        ->assertDontSee('data-test="instrument-badge"', false);
});

test('the profile lists every instrument, main one first', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    instrumentsMembership($viewer, $ensemble);
    $player = instrumentsMembership(User::factory()->create(), $ensemble);
    givePlays($player, [Instrument::Trombone, Instrument::Euphonium, Instrument::Tuba], Instrument::Tuba);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $player))
        ->assertSee('data-test="profile-instruments"', false)
        ->assertSee('Tuba, Trombone, Euphonium');
});

test('instruments are per ensemble', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = instrumentsMembership($user, $here);
    $other = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($other, [Instrument::Piano]);
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('instruments', ['drums'])->call('save');

    expect(playsOf($membership))->toBe(['drums'])
        ->and(playsOf($other))->toBe(['piano']);
});

test('For all ensemblx memberships copies the instruments too', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = instrumentsMembership($user, $here);
    $other = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($other, [Instrument::Piano]);
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['drums', 'percussion'])
        ->set('primary_instrument', 'percussion')
        ->set('everywhere', true)
        ->call('save')
        ->assertHasNoErrors();

    foreach ([$membership, $other] as $each) {
        expect(playsOf($each))->toBe(['drums', 'percussion'])
            ->and($each->fresh()->primary_instrument)->toBe(Instrument::Percussion);
    }
});

test('instrument changes are written to the activity log', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($membership, [Instrument::Oboe]);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('instruments', ['oboe', 'bassoon'])
        ->set('primary_instrument', 'bassoon')
        ->call('save');

    $activity = Activity::where('log_name', 'profiles')->sole();

    expect($activity->properties['old'])->toBe(['primary_instrument' => 'oboe', 'instruments' => ['oboe']])
        ->and($activity->properties['attributes'])->toBe(['primary_instrument' => 'bassoon', 'instruments' => ['bassoon', 'oboe']]);
});

test('saving the same instruments logs nothing', function () {
    $user = User::factory()->create();
    $membership = instrumentsMembership($user, Ensemble::factory()->create());
    givePlays($membership, [Instrument::Oboe, Instrument::Bassoon], Instrument::Bassoon);

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->call('save')->assertHasNoErrors();

    expect(Activity::where('log_name', 'profiles')->count())->toBe(0);
});
