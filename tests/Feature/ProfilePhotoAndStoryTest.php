<?php

use App\Enums\Instrument;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Support\ProfileStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

function storyMembership(User $user, Ensemble $ensemble, array $profile = []): Membership
{
    $ensemble->users()->attach($user, ['role' => Role::Member, ...$profile]);

    return Membership::where('user_id', $user->id)->where('ensemble_id', $ensemble->id)->sole();
}

/**
 * The profile as plain sentences.
 *
 * @return list<string>
 */
function storyText(Membership $membership): array
{
    return array_map(
        fn ($sentence) => html_entity_decode(strip_tags((string) $sentence), ENT_QUOTES),
        ProfileStory::for($membership->fresh()->load('user', 'instruments'), 'band'),
    );
}

// Photo

test('you can add a photo to your profile', function () {
    $user = User::factory()->create();
    $membership = storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('photo', UploadedFile::fake()->image('me.jpg', 400, 400))
        ->call('save')
        ->assertHasNoErrors();

    $path = $membership->fresh()->photo_path;

    expect($path)->toStartWith('photos/');
    Storage::disk('public')->assertExists($path);
});

test('photos up to 8 MB in PNG, JPG or WebP are fine, others are not', function (UploadedFile $file, bool $ok) {
    $user = User::factory()->create();
    storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    $test = Livewire::test('pages::profile.edit')->set('photo', $file)->call('save');

    $ok ? $test->assertHasNoErrors() : $test->assertHasErrors('photo');
})->with([
    'jpg 8 MB' => fn () => [UploadedFile::fake()->image('me.jpg')->size(8192), true],
    'png' => fn () => [UploadedFile::fake()->image('me.png'), true],
    'too big' => fn () => [UploadedFile::fake()->image('me.jpg')->size(8193), false],
    'gif' => fn () => [UploadedFile::fake()->image('me.gif'), false],
    'not a picture' => fn () => [UploadedFile::fake()->create('me.pdf', 10, 'application/pdf'), false],
]);

test('a new photo replaces the old one and the old file goes', function () {
    $user = User::factory()->create();
    $membership = storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('photo', UploadedFile::fake()->image('one.jpg'))->call('save');
    $first = $membership->fresh()->photo_path;

    Livewire::test('pages::profile.edit')->set('photo', UploadedFile::fake()->image('two.jpg'))->call('save');

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($membership->fresh()->photo_path);
});

test('you can remove your photo', function () {
    $user = User::factory()->create();
    $membership = storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('photo', UploadedFile::fake()->image('me.jpg'))->call('save');
    $path = $membership->fresh()->photo_path;

    Livewire::test('pages::profile.edit')->call('removePhoto');

    expect($membership->fresh()->photo_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
    expect(Activity::where('log_name', 'profiles')->latest('id')->first()->description)->toBe('Removed their profile photo');
});

test('the photo is per ensemble', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = storyMembership($user, $here);
    $other = storyMembership($user, Ensemble::factory()->create());
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')->set('photo', UploadedFile::fake()->image('me.jpg'))->call('save');

    expect($membership->fresh()->photo_path)->not->toBeNull()
        ->and($other->fresh()->photo_path)->toBeNull();
});

test('For all ensemblx memberships copies the photo, and removing it in one band keeps it in the others', function () {
    $user = User::factory()->create();
    $here = Ensemble::factory()->create();
    $membership = storyMembership($user, $here);
    $other = storyMembership($user, Ensemble::factory()->create());
    $user->forceFill(['current_ensemble_id' => $here->id])->save();

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('photo', UploadedFile::fake()->image('me.jpg'))
        ->set('everywhere', true)
        ->call('save');

    $path = $membership->fresh()->photo_path;

    expect($other->fresh()->photo_path)->toBe($path);

    Livewire::test('pages::profile.edit')->call('removePhoto');

    expect($other->fresh()->photo_path)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

test('the profile shows the photo, or initials when there is none', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    storyMembership($viewer, $ensemble);
    $withPhoto = storyMembership(User::factory()->create(), $ensemble, ['photo_path' => 'photos/abc.jpg']);
    $without = storyMembership(User::factory()->create(['first_name' => 'Kylie', 'last_name' => 'Nguyen']), $ensemble);

    $this->actingAs($viewer);

    $this->get(route('ensemble.members.show', $withPhoto))
        ->assertSee('data-test="profile-photo"', false)
        ->assertSee('photos/abc.jpg');

    $this->get(route('ensemble.members.show', $without))
        ->assertSee('data-test="profile-initials"', false)
        ->assertSee('KN');
});

// The friendly note

test('the profile reads as a short note in the person\'s own voice', function () {
    $user = User::factory()->create(['first_name' => 'Kylie']);
    $membership = storyMembership($user, Ensemble::factory()->create(), [
        'town' => 'Bendigo',
        'fun_fact' => 'I once played for the Queen.',
        'phone' => '0412 345 678',
    ]);
    $membership->instruments()->createMany([['instrument' => Instrument::Trumpet], ['instrument' => Instrument::Cornet]]);
    $membership->update(['primary_instrument' => Instrument::Trumpet]);

    $story = storyText($membership);

    expect($story)->toHaveCount(4)
        ->and($story[0])->toContain('Kylie')->toContain('Bendigo')
        ->and($story[1])->toContain('Trumpet')->toContain('Cornet')
        ->and($story[2])->toContain('I once played for the Queen.')
        ->and($story[3])->toContain('0412 345 678');
});

test('every way of saying something includes the details', function () {
    foreach (ProfileStory::PHRASES as $key => $phrases) {
        expect($phrases)->toHaveCount(4);

        $needs = match ($key) {
            'intro' => [':name'],
            'intro_town' => [':name', ':town'],
            'one_instrument' => [':main'],
            'instruments' => [':main', ':others'],
            'fun_fact' => [':fact'],
            'birthday_star_sign' => [':birthday', ':sign'],
            'birthday' => [':birthday'],
            'star_sign' => [':sign'],
            'phone' => [':phone'],
        };

        foreach ($phrases as $phrase) {
            foreach ($needs as $placeholder) {
                expect($phrase)->toContain($placeholder);
            }
        }
    }
});

test('empty fields leave their sentence out', function () {
    $membership = storyMembership(User::factory()->create(['first_name' => 'Sam']), Ensemble::factory()->create());

    $story = storyText($membership);

    expect($story)->toHaveCount(1)
        ->and($story[0])->toBe(str_replace(':name', 'Sam', ProfileStory::PHRASES['intro'][ProfileStory::variant($membership, 'intro')]));
});

test('the same person always reads the same way', function () {
    $membership = storyMembership(User::factory()->create(), Ensemble::factory()->create(), ['town' => 'Kyneton', 'fun_fact' => 'I juggle.']);

    expect(storyText($membership))->toBe(storyText($membership));
});

test('different people get different wording', function () {
    $ensemble = Ensemble::factory()->create();
    $variants = collect(range(1, 12))
        ->map(fn () => ProfileStory::variant(storyMembership(User::factory()->create(), $ensemble), 'intro'))
        ->unique();

    expect($variants->count())->toBeGreaterThan(1);
});

test('what people type is escaped, the phone is a link', function () {
    $membership = storyMembership(User::factory()->create(['first_name' => 'Sam']), Ensemble::factory()->create(), [
        'fun_fact' => '<script>alert(1)</script>',
        'phone' => '0412 345 678',
    ]);

    $html = implode(' ', array_map('strval', ProfileStory::for($membership->fresh()->load('user', 'instruments'), 'band')));

    expect($html)->not->toContain('<script>')
        ->and($html)->toContain('&lt;script&gt;')
        ->and($html)->toContain('href="tel:0412345678"');
});

// Gentle nudges

test('your own profile gently suggests what to add, never the phone', function () {
    $user = User::factory()->create();
    $membership = storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $membership))
        ->assertSee('data-test="profile-nudges"', false)
        ->assertSee('Add a photo')
        ->assertSee('Add the instruments you play.')
        ->assertSee('Add your town')
        ->assertSee('Add a fun fact')
        ->assertDontSee('Add your phone');
});

test('nudges go away once things are filled in', function () {
    $user = User::factory()->create();
    $membership = storyMembership($user, Ensemble::factory()->create(), [
        'town' => 'Bendigo',
        'fun_fact' => 'I juggle.',
        'photo_path' => 'photos/me.jpg',
    ]);
    $membership->instruments()->create(['instrument' => Instrument::Tuba]);

    $this->actingAs($user)
        ->get(route('ensemble.members.show', $membership))
        ->assertDontSee('data-test="profile-nudges"', false);
});

test('other people never see the nudges', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    storyMembership($viewer, $ensemble);
    $membership = storyMembership(User::factory()->create(), $ensemble);

    $this->actingAs($viewer)
        ->get(route('ensemble.members.show', $membership))
        ->assertDontSee('data-test="profile-nudges"', false);
});

// Friendly upload

test('the photo picker is a clear button, not a bare file box', function () {
    $user = User::factory()->create();
    storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user)
        ->get(route('member-profile.edit'))
        ->assertSee('data-test="choose-photo-button"', false)
        ->assertSee('Upload a photo');

    Membership::where('user_id', $user->id)->update(['photo_path' => 'photos/me.jpg']);

    $this->get(route('member-profile.edit'))->assertSee('Change photo');
});

test('a photo problem is explained as soon as it is picked', function (UploadedFile $file, string $message) {
    $user = User::factory()->create();
    storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('photo', $file)
        ->assertHasErrors('photo')
        ->assertSee($message);
})->with([
    'too big' => fn () => [UploadedFile::fake()->image('me.jpg')->size(9000), 'That photo is too big. Please pick one under 8 MB.'],
    'wrong kind' => fn () => [UploadedFile::fake()->image('me.gif'), 'Please pick a PNG, JPG or WebP photo.'],
]);

test('a good photo is ready to save', function () {
    $user = User::factory()->create();
    storyMembership($user, Ensemble::factory()->create());

    $this->actingAs($user);

    Livewire::test('pages::profile.edit')
        ->set('photo', UploadedFile::fake()->image('me.jpg'))
        ->assertHasNoErrors()
        ->assertSee('Press Save to keep it.');
});
