<?php

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Enum;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Put a new person in the ensemble with a role and return them.
 */
function settingsPerson(Ensemble $ensemble, Role $role = Role::Member, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

function settingsMembership(User $user, Ensemble $ensemble): Membership
{
    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

// Short name

test('a new ensemble gets a short name from its initials', function (string $name, string $short) {
    expect(Ensemble::factory()->create(['name' => $name])->short_name)->toBe($short);
})->with([
    ['Bendigo Big Band', 'BBB'],
    ['ballarat concert band', 'BCB'],
    ['Castlemaine & District Community Brass Band of Old Victoria', 'CDCBBOOV'],
    ['Ensemble', 'Ensemble'],
]);

test('a short name given at the start is kept', function () {
    expect(Ensemble::factory()->create(['name' => 'Bendigo Big Band', 'short_name' => 'Bendy'])->short_name)->toBe('Bendy');
});

test('the Ensemble button in the menu bar shows the short name', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);

    $page = $this->actingAs(settingsPerson($ensemble))->get(route('dashboard'))->getContent();

    preg_match('/<a\b[^>]*data-test="nav-ensemble"[^>]*>(.*?)<\/a>/s', $page, $match);

    expect(trim(strip_tags($match[1] ?? '')))->toBe('BBB');
});

// Who sees the tab and page

test('the settings page lives under /app in the Ensemble section', function () {
    expect(route('ensemble.settings', absolute: false))->toBe('/app/ensemble/settings');
});

test('admins and moderators see the Settings tab, members and guests do not', function (Role $role, bool $sees) {
    $ensemble = Ensemble::factory()->create();

    $response = $this->actingAs(settingsPerson($ensemble, $role))->get(route('ensemble.members'));

    $sees
        ? $response->assertSee('data-test="settings-tab"', false)
        : $response->assertDontSee('data-test="settings-tab"', false);
})->with([
    [Role::Admin, true],
    [Role::Moderator, true],
    [Role::Member, false],
    [Role::Guest, false],
]);

test('members and guests cannot open the settings page', function (Role $role) {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(settingsPerson($ensemble, $role))
        ->get(route('ensemble.settings'))
        ->assertNotFound();
})->with([Role::Member, Role::Guest]);

test('someone in no ensemble is sent home', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('ensemble.settings'))
        ->assertRedirect(route('dashboard'));
});

test('people who are not logged in are sent to log in', function () {
    $this->get(route('ensemble.settings'))->assertRedirect(route('login'));
});

test('admins get a form to change the settings', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::WindEnsemble]);

    $this->actingAs(settingsPerson($ensemble, Role::Admin))
        ->get(route('ensemble.settings'))
        ->assertOk()
        ->assertSee('data-test="settings-form"', false)
        ->assertSeeInOrder(['Ensemble name', 'Short name', 'What kind of ensemble is it?', 'Contact person', 'Ensemble email', 'Time zone', 'Rehearsal address'])
        ->assertDontSee('data-test="admins-only-note"', false);
});

test('moderators see the settings but cannot change them, with a note that admins can', function () {
    $ensemble = Ensemble::factory()->create([
        'name' => 'Bendigo Big Band',
        'type' => EnsembleType::BigBand,
        'email' => 'hello@bbb.example',
        'rehearsal_address' => '12 View Street, Bendigo',
    ]);
    settingsPerson($ensemble, Role::Admin, ['first_name' => 'Alex', 'last_name' => 'Admin']);

    $this->actingAs(settingsPerson($ensemble, Role::Moderator))
        ->get(route('ensemble.settings'))
        ->assertOk()
        ->assertSee('Only admins can change these.')
        ->assertDontSee('data-test="settings-form"', false)
        ->assertSeeInOrder(['Bendigo Big Band', 'BBB', 'Big Band', 'Alex Admin', 'hello@bbb.example', 'Australia / Melbourne', '12 View Street, Bendigo']);
});

test('moderators cannot save settings', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);

    Livewire::actingAs(settingsPerson($ensemble, Role::Moderator))
        ->test('pages::ensemble.settings')
        ->set('name', 'Something Else')
        ->call('save')
        ->assertForbidden();

    expect($ensemble->fresh()->name)->toBe('Bendigo Big Band');
});

// Saving

test('admins can change every setting', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band', 'type' => EnsembleType::BigBand]);
    $admin = settingsPerson($ensemble, Role::Admin);
    $contact = settingsPerson($ensemble);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->assertSet('timezone', 'Australia/Melbourne')
        ->set('name', 'Bendigo Swing Band')
        ->set('short_name', 'Swingers')
        ->set('type', EnsembleType::JazzBand->value)
        ->set('contact_membership_id', (string) settingsMembership($contact, $ensemble)->id)
        ->set('email', 'hello@bsb.example')
        ->set('timezone', 'Australia/Perth')
        ->set('rehearsal_address', "Bendigo Town Hall\nHargreaves Street")
        ->call('save')
        ->assertHasNoErrors();

    $ensemble->refresh();

    expect($ensemble->name)->toBe('Bendigo Swing Band')
        ->and($ensemble->short_name)->toBe('Swingers')
        ->and($ensemble->type)->toBe(EnsembleType::JazzBand)
        ->and($ensemble->contactPerson()->is($contact))->toBeTrue()
        ->and($ensemble->email)->toBe('hello@bsb.example')
        ->and($ensemble->timezone)->toBe('Australia/Perth')
        ->and($ensemble->rehearsal_address)->toBe("Bendigo Town Hall\nHargreaves Street");
});

test('choosing Other asks what kind, and choosing a listed type clears it', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::Choir]);
    $admin = settingsPerson($ensemble, Role::Admin);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->assertDontSee('data-test="type-other"', false)
        ->set('type', EnsembleType::Other->value)
        ->assertSee('data-test="type-other"', false)
        ->call('save')
        ->assertHasErrors(['type_other' => 'required_if'])
        ->set('type_other', 'Ukulele Group')
        ->call('save')
        ->assertHasNoErrors();

    expect($ensemble->fresh()->type_other)->toBe('Ukulele Group');

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->set('type', EnsembleType::Choir->value)
        ->call('save');

    expect($ensemble->fresh()->type_other)->toBeNull();
});

test('settings are checked before saving', function (string $field, mixed $value, string $rule) {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field => $rule]);
})->with([
    'name is needed' => ['name', '', 'required'],
    'short name is needed' => ['short_name', '', 'required'],
    'short name is 8 or fewer' => ['short_name', 'NINECHARS', 'max'],
    'type must be on the list' => ['type', 'kazoo_choir', Enum::class],
    'email must look like one' => ['email', 'not an email', 'email'],
    'time zone must be real' => ['timezone', 'Mars/Olympus_Mons', 'timezone'],
]);

test('the contact person must be in this ensemble', function () {
    $ensemble = Ensemble::factory()->create();
    $other = Ensemble::factory()->create();
    $outsider = settingsPerson($other);

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('contact_membership_id', (string) settingsMembership($outsider, $other)->id)
        ->call('save')
        ->assertHasErrors(['contact_membership_id' => 'exists']);
});

test('optional settings can be left empty', function () {
    $ensemble = Ensemble::factory()->create(['email' => 'old@example.com', 'rehearsal_address' => 'Old hall']);

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('email', '')
        ->set('rehearsal_address', '')
        ->set('contact_membership_id', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($ensemble->fresh())
        ->email->toBeNull()
        ->rehearsal_address->toBeNull()
        ->contact_membership_id->toBeNull();
});

test('changes are written to the activity log with before and after', function () {
    $ensemble = Ensemble::factory()->create(['name' => 'Bendigo Big Band']);
    $admin = settingsPerson($ensemble, Role::Admin);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->set('name', 'Bendigo Swing Band')
        ->call('save');

    $entry = Activity::where('log_name', 'ensembles')->where('event', 'updated')->sole();

    expect($entry->subject->is($ensemble))->toBeTrue()
        ->and($entry->causer->is($admin))->toBeTrue()
        ->and($entry->properties['old'])->toBe(['name' => 'Bendigo Big Band'])
        ->and($entry->properties['attributes'])->toBe(['name' => 'Bendigo Swing Band']);
});

test('saving without changes writes nothing to the activity log', function () {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->call('save')
        ->assertHasNoErrors();

    expect(Activity::where('log_name', 'ensembles')->where('event', 'updated')->count())->toBe(0);
});

// Contact person falls back to an admin

test('with nobody picked, the contact is the admin who has been in the ensemble longest', function () {
    $ensemble = Ensemble::factory()->create();

    Carbon::setTestNow('2026-01-01');
    $first = settingsPerson($ensemble, Role::Admin);
    Carbon::setTestNow('2026-02-01');
    settingsPerson($ensemble, Role::Admin);
    Carbon::setTestNow();

    expect($ensemble->contactPerson()->is($first))->toBeTrue();
});

test('when the contact person leaves, the contact falls back to an admin', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = settingsPerson($ensemble, Role::Admin);
    $contact = settingsPerson($ensemble);

    $ensemble->update(['contact_membership_id' => settingsMembership($contact, $ensemble)->id]);
    expect($ensemble->fresh()->contactPerson()->is($contact))->toBeTrue();

    $ensemble->users()->detach($contact);

    expect($ensemble->fresh()->contact_membership_id)->toBeNull()
        ->and($ensemble->fresh()->contactPerson()->is($admin))->toBeTrue();
});

test('a new ensemble starts on Melbourne time', function () {
    expect(Ensemble::factory()->create()->fresh()->timezone)->toBe('Australia/Melbourne');
});

// Logo

test('admins can upload a logo, and it shows in the top bar', function () {
    Storage::fake('public');
    $ensemble = Ensemble::factory()->create();
    $admin = settingsPerson($ensemble, Role::Admin);

    Livewire::actingAs($admin)
        ->test('pages::ensemble.settings')
        ->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))
        ->call('save')
        ->assertHasNoErrors();

    $path = $ensemble->fresh()->logo_path;

    expect($path)->not->toBeNull();
    Storage::disk('public')->assertExists($path);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSee('data-test="ensemble-logo"', false)
        ->assertSee($ensemble->fresh()->logoUrl());

    expect(Activity::where('log_name', 'ensembles')->where('event', 'updated')->sole()->properties['attributes'])
        ->toBe(['logo_path' => $path]);
});

test('no logo means nothing extra in the top bar', function () {
    $ensemble = Ensemble::factory()->create();

    $this->actingAs(settingsPerson($ensemble))
        ->get(route('dashboard'))
        ->assertDontSee('data-test="ensemble-logo"', false);
});

test('a new logo replaces the old file', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/old.png', 'old');
    $ensemble = Ensemble::factory()->create(['logo_path' => 'logos/old.png']);

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('logo', UploadedFile::fake()->image('new.png'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing('logos/old.png');
    Storage::disk('public')->assertExists($ensemble->fresh()->logo_path);
});

test('admins can remove the logo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/old.png', 'old');
    $ensemble = Ensemble::factory()->create(['logo_path' => 'logos/old.png']);

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->call('removeLogo');

    expect($ensemble->fresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing('logos/old.png');
    expect(Activity::where('log_name', 'ensembles')->where('event', 'updated')->sole()->properties['old'])
        ->toBe(['logo_path' => 'logos/old.png']);
});

test('moderators cannot upload or remove the logo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/old.png', 'old');
    $ensemble = Ensemble::factory()->create(['logo_path' => 'logos/old.png']);

    Livewire::actingAs(settingsPerson($ensemble, Role::Moderator))
        ->test('pages::ensemble.settings')
        ->assertSee('data-test="current-logo"', false)
        ->call('removeLogo')
        ->assertForbidden();

    expect($ensemble->fresh()->logo_path)->toBe('logos/old.png');
});

test('the logo must be a picture of 2 MB or less', function (UploadedFile $file, string $rule) {
    Storage::fake('public');
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('logo', $file)
        ->call('save')
        ->assertHasErrors(['logo' => $rule]);

    expect($ensemble->fresh()->logo_path)->toBeNull();
})->with([
    'not a picture' => [fn () => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'image'],
    'too big' => [fn () => UploadedFile::fake()->image('huge.png')->size(3000), 'max'],
]);

test('the logo picker is a clear button, not a bare file box', function () {
    $ensemble = Ensemble::factory()->create();
    $admin = settingsPerson($ensemble, Role::Admin);

    $this->actingAs($admin)
        ->get(route('ensemble.settings'))
        ->assertSee('data-test="choose-logo-button"', false)
        ->assertSee('Upload a logo');

    $ensemble->update(['logo_path' => 'logos/ours.png']);

    $this->get(route('ensemble.settings'))->assertSee('Change logo');
});

test('a logo problem is explained as soon as it is picked', function (UploadedFile $file, string $message) {
    Storage::fake('public');
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('logo', $file)
        ->assertHasErrors('logo')
        ->assertSee($message);
})->with([
    'too big' => fn () => [UploadedFile::fake()->image('huge.png')->size(3000), 'That logo is too big. Please pick one under 2 MB.'],
    'wrong kind' => fn () => [UploadedFile::fake()->image('logo.gif'), 'Please pick a PNG, JPG or WebP logo.'],
]);

test('a good logo is ready to save', function () {
    Storage::fake('public');
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(settingsPerson($ensemble, Role::Admin))
        ->test('pages::ensemble.settings')
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->assertHasNoErrors()
        ->assertSee('Press Save to keep it.');
});

test('moderators see which people are admins under the read only note', function () {
    $ensemble = Ensemble::factory()->create();
    settingsPerson($ensemble, Role::Admin, ['first_name' => 'Zoe', 'last_name' => 'Admin']);
    settingsPerson($ensemble, Role::Admin, ['first_name' => 'Amy', 'last_name' => 'Boss']);
    settingsPerson($ensemble, Role::Member, ['first_name' => 'Not', 'last_name' => 'Listed']);

    $this->actingAs(settingsPerson($ensemble, Role::Moderator))
        ->get(route('ensemble.settings'))
        ->assertSee('data-test="admin-names"', false)
        ->assertSeeInOrder(['Only admins can change these.', 'Admins:', 'Amy Boss, Zoe Admin']);
});
