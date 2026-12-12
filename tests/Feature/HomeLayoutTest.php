<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function homeLayoutPerson(): User
{
    $ensemble = Ensemble::factory()->create();
    $user = User::factory()->create();
    $ensemble->users()->attach($user, ['role' => Role::Member]);
    Quote::factory()->for($ensemble)->create(['body' => 'Who moved my mute?']);

    return $user;
}

test('home splits into two equal columns on desktop and one column on phones', function () {
    $this->actingAs(homeLayoutPerson())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('class="flex flex-col gap-10 lg:grid lg:grid-cols-2 lg:items-start lg:gap-12 lg:relative" data-test="home-columns"', false)
        ->assertSee('class="contents lg:flex lg:flex-col lg:gap-10" data-test="home-left"', false);
});

test('a thin light grey line divides the two columns on desktop only, short of both ends', function () {
    $this->actingAs(homeLayoutPerson())
        ->get(route('dashboard'))
        ->assertSee('class="pointer-events-none absolute inset-y-14 left-1/2 hidden w-px bg-zinc-200 lg:block dark:bg-zinc-700" aria-hidden="true" data-test="home-divider"', false)
        ->assertSeeInOrder([
            'data-test="home-columns"',
            'data-test="home-divider"',
            'data-test="home-left"',
        ], false);
});

test('the quote sits in the left column and upcoming events in the right', function () {
    $this->actingAs(homeLayoutPerson())
        ->get(route('dashboard'))
        ->assertSeeInOrder([
            'data-test="home-left"',
            'data-test="home-quote"',
            'data-test="home-right"',
            'data-test="home-events-empty"',
        ], false);
});

test('events on Home are listed one per row so they fit the half width column', function () {
    $view = file_get_contents(resource_path('views/pages/home/⚡upcoming.blade.php'));

    expect($view)->not->toContain('lg:grid-cols-2');
});

test('upcoming birthdays sit in the left column, under the quote and before the events', function () {
    $user = homeLayoutPerson();
    $ensemble = $user->ensembles()->first();
    $friend = User::factory()->create(['first_name' => 'Sam', 'last_name' => 'Lee']);
    $friend->forceFill(['birthday_day' => now()->addDays(2)->day, 'birthday_month' => now()->addDays(2)->month])->save();
    $ensemble->users()->attach($friend, ['role' => Role::Member]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSeeInOrder([
            'data-test="home-left"',
            'data-test="home-quote"',
            'data-test="home-birthdays"',
            'data-test="home-right"',
        ], false);
});

test('on phones birthdays come after the events, with activity and faces', function () {
    $page = $this->actingAs(homeLayoutPerson())->get(route('dashboard'))->getContent();

    // Everything wrapped in max-lg:order-1 drops below the events on phones; birthdays must be inside the first one.
    $beforeWrapper = str($page)->before('class="max-lg:order-1"')->toString();
    $firstWrapper = str($page)->after('class="max-lg:order-1"')->before('data-test="home-activity"')->toString();

    expect($beforeWrapper)->not->toContain('data-test="home-birthdays')
        ->and($firstWrapper)->toContain('data-test="home-birthdays');
});

test('the left column starts with a Your ensemblx overview heading, above the quote', function () {
    $this->actingAs(homeLayoutPerson())
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="home-left"', 'data-test="home-overview-heading"', 'Your ensemblx overview', 'data-test="home-quote"', 'data-test="home-right"'], false);
});
