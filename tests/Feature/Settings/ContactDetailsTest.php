<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('the profile page shows the contact fields and the visibility notice', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Contact phone')
        ->assertSee('Town')
        ->assertSee('Your phone and town are visible to the admins and moderators of your ensembles.');
});

test('a user can save their phone and town', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('phone', ' +61 (0)412 345-678 ')
        ->set('town', ' Ballarat ')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->phone)->toBe('+61 (0)412 345-678');
    expect($user->town)->toBe('Ballarat');
});

test('a user can clear their phone and town', function () {
    $user = User::factory()->create(['phone' => '0412 345 678', 'town' => 'Ballarat']);

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->assertSet('phone', '0412 345 678')
        ->assertSet('town', 'Ballarat')
        ->set('phone', '')
        ->set('town', '   ')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->phone)->toBeNull();
    expect($user->town)->toBeNull();
});

test('both fields are optional', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->phone)->toBeNull();
    expect($user->town)->toBeNull();
});

test('an unreasonable phone number is refused', function (string $phone) {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('phone', $phone)
        ->call('updateProfileInformation')
        ->assertHasErrors(['phone']);
})->with([
    'letters' => 'call me maybe',
    'too few digits' => '123',
    'too long' => str_repeat('1', 31),
    'plus in the middle' => '0412+345678',
]);

test('a town longer than 100 characters is refused', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('town', str_repeat('a', 101))
        ->call('updateProfileInformation')
        ->assertHasErrors(['town']);
});

test('the members list leaves out email, phone and town', function () {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    $ensemble->addMember($viewer, SecLevel::Admin);
    $member = User::factory()->create(['phone' => '0412 345 678', 'town' => 'Ballarat']);
    $ensemble->addMember($member, SecLevel::Member);

    $this->actingAs($viewer)->get(route('ensembles.admin.members', $ensemble))
        ->assertOk()
        ->assertSee($member->name)
        ->assertDontSee($member->email)
        ->assertDontSee('0412 345 678')
        ->assertDontSee('Ballarat');
});

test('admins and moderators see phone and town on the member page', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    $ensemble->addMember($viewer, $seclevel);
    $member = User::factory()->create(['phone' => '0412 345 678', 'town' => 'Ballarat']);
    $ensemble->addMember($member, SecLevel::Member);

    $this->actingAs($viewer)->get(route('ensembles.admin.members.show', [$ensemble, $member]))
        ->assertOk()
        ->assertSee('0412 345 678')
        ->assertSee('Ballarat');
})->with([SecLevel::Admin, SecLevel::Moderator]);

test('members and guests still cannot open the members page', function (SecLevel $seclevel) {
    $ensemble = Ensemble::factory()->create();
    $viewer = User::factory()->create();
    $ensemble->addMember($viewer, $seclevel);

    $this->actingAs($viewer)->get(route('ensembles.admin.members', $ensemble))->assertForbidden();
})->with([SecLevel::Member, SecLevel::Guest]);
