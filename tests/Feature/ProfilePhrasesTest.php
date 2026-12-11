<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\ProfilePhrase;
use App\Models\User;
use App\Support\ProfileStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

test('the phrases page lives in the super admin section', function () {
    expect(route('super-admin.phrases', absolute: false))->toBe('/app/super-admin/phrases');

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertSee('data-test="super-admin-nav-phrases"', false);
});

test('only the super admin can open the phrases page', function () {
    $this->get(route('super-admin.phrases'))->assertRedirect(route('login'));

    $admin = User::factory()->create();
    Ensemble::factory()->create()->users()->attach($admin, ['role' => Role::Admin]);

    $this->actingAs($admin)->get(route('super-admin.phrases'))->assertForbidden();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.phrases'))
        ->assertOk()
        ->assertSee('data-test="phrases-form"', false)
        ->assertSee('Hey there, :name here.');
});

test('the page starts with one line per way of saying it', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test('pages::super-admin.phrases')
        ->assertSet('phrases.intro', implode("\n", ProfileStory::PHRASES['intro']));
});

test('the super admin can change the wording and profiles use it', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test('pages::super-admin.phrases')
        ->set('phrases.intro', "Kia ora, I'm :name.\n\n   Howdy,   I'm :name.  ")
        ->call('save')
        ->assertHasNoErrors();

    expect(ProfilePhrase::where('key', 'intro')->sole()->phrases)->toBe(["Kia ora, I'm :name.", "Howdy, I'm :name."]);

    $user = User::factory()->create(['first_name' => 'Sam']);
    $ensemble = Ensemble::factory()->create();
    $ensemble->users()->attach($user, ['role' => Role::Member]);
    $membership = Membership::where('user_id', $user->id)->sole()->load('user', 'instruments');

    $intro = html_entity_decode(strip_tags((string) ProfileStory::for($membership, 'band')[0]), ENT_QUOTES);

    expect($intro)->toBeIn(["Kia ora, I'm Sam.", "Howdy, I'm Sam."]);
});

test('every line must mention the details it is about', function (string $key, string $text) {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test('pages::super-admin.phrases')
        ->set('phrases.'.$key, $text)
        ->call('save')
        ->assertHasErrors('phrases.'.$key);

    expect(ProfilePhrase::count())->toBe(0);
})->with([
    'no name' => ['intro', 'Hello there.'],
    'no town' => ['intro_town', 'Hi, I\'m :name.'],
    'no others' => ['instruments', 'I play :main.'],
    'no phone' => ['phone', 'Call me maybe.'],
    'empty' => ['fun_fact', "  \n  "],
    'too long' => ['fun_fact', ':fact '.str_repeat('a', 300)],
]);

test('the phone sentence may mention the ensemble word', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test('pages::super-admin.phrases')
        ->set('phrases.phone', 'Ring :phone, but keep it in the :ensemble.')
        ->call('save')
        ->assertHasNoErrors();
});

test('changes are logged, and saving the defaults stores nothing', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test('pages::super-admin.phrases')->call('save');

    expect(ProfilePhrase::count())->toBe(0)
        ->and(Activity::where('log_name', 'super-admin')->count())->toBe(0);

    Livewire::test('pages::super-admin.phrases')
        ->set('phrases.fun_fact', 'Fun fact: :fact')
        ->call('save');

    $activity = Activity::where('log_name', 'super-admin')->sole();

    expect($activity->description)->toBe('Changed the profile phrases')
        ->and($activity->properties['attributes'])->toBe(['fun_fact' => ['Fun fact: :fact']]);
});

test('Use the defaults puts a sentence back', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    ProfilePhrase::create(['key' => 'intro', 'phrases' => ["Howdy, I'm :name."]]);

    Livewire::test('pages::super-admin.phrases')
        ->assertSet('phrases.intro', "Howdy, I'm :name.")
        ->call('useDefaults', 'intro')
        ->call('save')
        ->assertHasNoErrors();

    expect(ProfilePhrase::count())->toBe(0);
});
