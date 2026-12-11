<?php

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\EnsembleTypeWord;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function wordsPersonIn(Ensemble $ensemble, Role $role = Role::Member): User
{
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => $role]);

    return $user;
}

// The words

test('each type starts with a word from its name', function (EnsembleType $type, string $word) {
    expect($type->word())->toBe($word);
})->with([
    [EnsembleType::ConcertBand, 'band'],
    [EnsembleType::BigBand, 'band'],
    [EnsembleType::PopBand, 'band'],
    [EnsembleType::Orchestra, 'orchestra'],
    [EnsembleType::StringOrchestra, 'orchestra'],
    [EnsembleType::Choir, 'choir'],
    [EnsembleType::WindEnsemble, 'ensemble'],
    [EnsembleType::ChamberEnsemble, 'ensemble'],
    [EnsembleType::Other, 'ensemble'],
]);

test('a saved word wins over the starting word', function () {
    EnsembleTypeWord::create(['type' => EnsembleType::BigBand, 'word' => 'big band']);

    expect(EnsembleType::BigBand->word())->toBe('big band')
        ->and(Ensemble::factory()->create(['type' => EnsembleType::BigBand])->word())->toBe('big band')
        ->and(EnsembleType::ConcertBand->word())->toBe('band');
});

test('Other always says ensemble', function () {
    EnsembleTypeWord::create(['type' => EnsembleType::Other, 'word' => 'group']);

    expect(EnsembleType::Other->word())->toBe('ensemble');
});

// Where the words show

test('the Ensemble section uses the ensemble\'s word', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::Choir]);

    $this->actingAs(wordsPersonIn($ensemble))
        ->get(route('ensemble.members'))
        ->assertSee('Everything about your choir, in one place.');
});

test('the home screen uses the word of the ensemble you are looking at', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::Orchestra]);

    $this->actingAs(wordsPersonIn($ensemble))
        ->get(route('dashboard'))
        ->assertSee('As your orchestra gets going');
});

test('the home screen says ensemble for someone in no ensemble', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertSee('As your ensemble gets going');
});

test('the settings labels use the ensemble\'s word', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::ConcertBand]);

    $this->actingAs(wordsPersonIn($ensemble, Role::Admin))
        ->get(route('ensemble.settings'))
        ->assertSee('Band name')
        ->assertSee('Band email');
});

test('group screens use the ensemble\'s word', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::Choir]);
    $admin = wordsPersonIn($ensemble, Role::Admin);
    $group = Group::factory()->create(['ensemble_id' => $ensemble->id]);

    $this->actingAs($admin)->get(route('ensemble.groups.create'))
        ->assertSee('Everyone in the choir can see this group');

    $this->actingAs($admin)->get(route('ensemble.groups.show', $group))
        ->assertSee('Everyone in the choir who isn')
        ->assertSee('t in this group yet.', false);
});

test('a changed word shows straight away', function () {
    EnsembleTypeWord::create(['type' => EnsembleType::BigBand, 'word' => 'big band']);
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::BigBand]);

    $this->actingAs(wordsPersonIn($ensemble))
        ->get(route('ensemble.members'))
        ->assertSee('Everything about your big band, in one place.');
});

test('screens not about one ensemble still say ensemble', function () {
    $ensemble = Ensemble::factory()->create(['type' => EnsembleType::Choir]);

    $this->actingAs(wordsPersonIn($ensemble))
        ->get(route('ensembles.create'))
        ->assertSee('Start another ensemble')
        ->assertSee('Create my ensemble')
        ->assertDontSee('your choir');
});

// The super admin page

test('the words page lives in the super admin section', function () {
    expect(route('super-admin.words', absolute: false))->toBe('/app/super-admin/words');

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.ensembles'))
        ->assertSee('data-test="super-admin-nav-words"', false);
});

test('only the super admin can open the words page', function () {
    $this->get(route('super-admin.words'))->assertRedirect(route('login'));

    $ensemble = Ensemble::factory()->create();
    $this->actingAs(wordsPersonIn($ensemble, Role::Admin))
        ->get(route('super-admin.words'))
        ->assertForbidden();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('super-admin.words'))
        ->assertOk()
        ->assertSee('data-test="words-form"', false);
});

test('the page lists every type except Other with its word', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    $component = Livewire::actingAs($superAdmin)->test('pages::super-admin.words');

    expect($component->get('words'))->toHaveCount(count(EnsembleType::cases()) - 1)
        ->and($component->get('words.concert_band'))->toBe('band')
        ->and($component->get('words.choir'))->toBe('choir')
        ->and($component->get('words'))->not->toHaveKey('other');
});

test('the super admin can change a word, and it is logged', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    Livewire::actingAs($superAdmin)
        ->test('pages::super-admin.words')
        ->set('words.big_band', '  Big   Band ')
        ->call('save')
        ->assertHasNoErrors();

    expect(EnsembleType::BigBand->word())->toBe('big band')
        ->and(EnsembleTypeWord::count())->toBe(1);

    $entry = Activity::query()->where('log_name', 'super-admin')->sole();
    expect($entry->description)->toBe('Changed the ensemble words')
        ->and($entry->causer->is($superAdmin))->toBeTrue()
        ->and($entry->properties['old'])->toBe(['big_band' => 'band'])
        ->and($entry->properties['attributes'])->toBe(['big_band' => 'big band']);
});

test('saving with no changes stores and logs nothing', function () {
    Livewire::actingAs(User::factory()->superAdmin()->create())
        ->test('pages::super-admin.words')
        ->call('save')
        ->assertHasNoErrors();

    expect(EnsembleTypeWord::count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'super-admin')->count())->toBe(0);
});

test('a word must be letters, and not empty or too long', function (string $word) {
    Livewire::actingAs(User::factory()->superAdmin()->create())
        ->test('pages::super-admin.words')
        ->set('words.choir', $word)
        ->call('save')
        ->assertHasErrors('words.choir');

    expect(EnsembleType::Choir->word())->toBe('choir');
})->with(['', 'choir!', 'band 2', str_repeat('a', 31)]);

test('only the super admin can save words', function () {
    $ensemble = Ensemble::factory()->create();

    Livewire::actingAs(wordsPersonIn($ensemble, Role::Admin))
        ->test('pages::super-admin.words')
        ->assertForbidden();
});
