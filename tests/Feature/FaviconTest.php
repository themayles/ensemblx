<?php

it('links the favicon files from the page head', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('href="/favicon.ico"', false)
        ->assertSee('href="/favicon.svg"', false)
        ->assertSee('href="/apple-touch-icon.png"', false);
});

it('uses the ex mark in the ensemblx colours, softer in dark mode', function () {
    $svg = file_get_contents(public_path('favicon.svg'));

    expect($svg)
        ->toContain('#c2410c')
        ->toContain('#fbf7f1')
        ->toContain('prefers-color-scheme:dark')
        ->toContain('#fb923c');

    [$width, $height] = getimagesize(public_path('apple-touch-icon.png'));

    expect($width)->toBe(180)
        ->and($height)->toBe(180);

    expect(file_exists(public_path('favicon.ico')))->toBeTrue();
});
