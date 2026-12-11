<?php

use App\Enums\EventAnswer;
use App\Enums\Instrument;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

/**
 * Someone in the ensemble, with a photo for this band when a path is given.
 */
function photoPerson(Ensemble $ensemble, string $first, string $last, ?string $photo = null, Role $role = Role::Member): Membership
{
    $user = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
    $ensemble->users()->attach($user, ['role' => $role, 'photo_path' => $photo]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// The circle itself

test('a photo shows as a small round picture', function () {
    $html = Blade::render('<x-member-photo name="Amy Lee" url="https://example.test/amy.jpg" />');

    expect($html)->toContain('src="https://example.test/amy.jpg"')
        ->toContain('rounded-full')
        ->toContain('data-test="member-photo"')
        ->not->toContain('member-initials');
});

test('with no photo, initials show in a circle instead', function () {
    $html = Blade::render('<x-member-photo name="Amy Lee" />');

    expect($html)->toContain('data-test="member-initials"')
        ->toContain('>AL<')
        ->not->toContain('<img');
});

test('initials use the first and last name only', function () {
    expect(Blade::render('<x-member-photo name="Mary Jane Watson" />'))->toContain('>MW<')
        ->and(Blade::render('<x-member-photo name="Cher" />'))->toContain('>C<');
});

// Where it shows

test('Ensemble Members shows each person\'s photo for this band, or their initials', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = photoPerson($ensemble, 'Amy', 'Lee', 'photos/amy.jpg');
    photoPerson($ensemble, 'Ben', 'Nash');

    $this->actingAs($amy->user)->get(route('ensemble.members'))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url('photos/amy.jpg'))
        ->assertSee('>BN<', false);
});

test('the photo shown is the one for this band, not another band', function () {
    $band = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $amy = photoPerson($band, 'Amy', 'Lee');
    $amy->user->ensembles()->attach($other, ['role' => Role::Member, 'photo_path' => 'photos/other-band.jpg']);
    $amy->user->forceFill(['current_ensemble_id' => $band->id])->save();

    $this->actingAs($amy->user)->get(route('ensemble.members'))
        ->assertOk()
        ->assertDontSee('photos/other-band.jpg')
        ->assertSee('>AL<', false);
});

test('Band admin Members shows photos', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = photoPerson($ensemble, 'Amy', 'Lee', 'photos/amy.jpg', Role::Admin);

    $this->actingAs($admin->user)->get(route('admin.members'))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url('photos/amy.jpg'));
});

test('Band admin Instruments shows photos', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = photoPerson($ensemble, 'Amy', 'Lee', 'photos/amy.jpg', Role::Admin);
    $admin->instruments()->create(['instrument' => Instrument::Flute]);

    $this->actingAs($admin->user)->get(route('admin.instruments'))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url('photos/amy.jpg'));
});

test('a group\'s people show photos', function () {
    $ensemble = Ensemble::factory()->create();
    $amy = photoPerson($ensemble, 'Amy', 'Lee', 'photos/amy.jpg');
    $group = Group::factory()->for($ensemble)->create(['is_public' => true]);
    $group->memberships()->attach($amy->id);

    $this->actingAs($amy->user)->get(route('ensemble.groups.show', $group))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url('photos/amy.jpg'));
});

test('Who\'s coming on an event shows photos and initials', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = photoPerson($ensemble, 'Amy', 'Lee', 'photos/amy.jpg', Role::Admin);
    $ben = photoPerson($ensemble, 'Ben', 'Nash');
    $group = Group::factory()->for($ensemble)->create();
    $group->memberships()->attach([$admin->id, $ben->id]);
    $event = Event::factory()->for($ensemble)->create();
    $event->groups()->attach($group);
    EventReply::create(['event_id' => $event->id, 'membership_id' => $admin->id, 'answer' => EventAnswer::Yes]);

    $this->actingAs($admin->user)->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('data-test="who-is-coming"', false)
        ->assertSee(Storage::disk('public')->url('photos/amy.jpg'))
        ->assertSeeInOrder(['Coming', 'Amy Lee', 'Not answered yet', 'BN', 'Ben Nash'], false);
});
