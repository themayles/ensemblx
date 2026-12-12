<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the home screen has a top bar and no sidebar', function () {
    $user = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Citizen']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="home-link"', false)
        ->assertSee('data-test="account-menu-button"', false)
        ->assertDontSee('data-flux-sidebar', false)
        ->assertSee('Settings')
        ->assertSee('Log out');
});

test('the home screen greets people by their first name', function () {
    $user = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Citizen']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('Hi Jamie, welcome in.')
        ->assertSee("It's nice and quiet in here.");
});

test('settings use friendly words', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Settings')
        ->assertSee('Name and email')
        ->assertSee('Password and log in')
        ->assertSee('Light or dark');
});

test('the welcome page invites people to log in or create an account', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('A friendly home for your band, orchestra or ensemble.')
        ->assertSee(route('login'))
        ->assertSee(route('register'));
});

test('the welcome page sends logged in people to their home', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Go to your home')
        ->assertSee(route('dashboard'));
});

test('the log in page uses friendly words', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('New here?');
});

test('page titles are big and bold, and grow on wider screens', function () {
    $user = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Citizen']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('text-2xl! font-black! tracking-tight! sm:text-3xl!', false);
});

test('text grows a little on wider screens and big monitors', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain('font-size: 106.25%')
        ->toContain('@media (min-width: 640px)')
        ->toContain('font-size: 112.5%')
        ->toContain('@media (min-width: 1536px)')
        ->toContain('font-size: 118.75%');
});

test('every page sits on one full width white sheet with side margins', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<main class="sm:px-6 sm:py-8 lg:px-10" data-test="page-main">', false)
        ->assertSee('data-test="page-sheet"', false)
        ->assertDontSee('max-w-6xl', false)
        ->assertDontSee('max-w-4xl', false);
});

test('paragraphs keep a comfortable reading width on the sheet', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain('.sheet p {')
        ->toContain('max-width: 75ch');
});

test('buttons are pill shaped', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toMatch('/\[data-flux-button\]\s*\{\s*border-radius:\s*9999px;/');
});

test('text uses a slate ink while borders and backgrounds stay warm', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain('--color-zinc-800: oklch(0.3209 0.0204 233.83);')
        ->toContain('--color-zinc-200: #e7e5e4;')
        ->toContain('--color-canvas: #fbf7f1;');
});

test('there is one top bar, and on a phone the section links drop to their own row', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect(substr_count($html, '<header'))->toBe(1)
        ->and(substr_count($html, '<nav'))->toBe(1)
        ->and($html)->toContain('order-last -mx-1 w-full py-2 sm:order-none');
});
