<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\User;
use App\Support\ActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

test('keeping All Members up to date is never credited to whoever is signed in', function () {
    $ensemble = Ensemble::factory()->create();
    Group::createAllMembersFor($ensemble);
    $admin = User::factory()->create();
    $ensemble->users()->attach($admin, ['role' => Role::Admin]);

    $this->actingAs($admin);
    $newcomer = User::factory()->create();
    $ensemble->users()->attach($newcomer, ['role' => Role::Member]);

    $entry = Activity::where('description', 'Joined automatically')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->causer_id)->toBeNull();
});

test('the band admin feed credits the All Members group to Maestro', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::createAllMembersFor($ensemble);
    activity('ensembles')->performedOn($group)->event('created')->log('Started the All Members group');

    $sentences = ActivityFeed::recent($ensemble)->pluck('sentence')->all();

    expect($sentences)->toContain('Maestro started the group All Members');
});

test('a person since deleted still reads as someone, not Maestro', function () {
    $ensemble = Ensemble::factory()->create();
    $group = Group::factory()->for($ensemble)->create(['name' => 'Flutes']);
    $person = User::factory()->create();
    activity('groups')->performedOn($group)->causedBy($person)->event('created')->log('Started the group');
    $person->delete();

    expect(ActivityFeed::recent($ensemble)->pluck('sentence')->all())->toContain('Someone started the group Flutes');
});
