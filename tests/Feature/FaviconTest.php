<?php

it('links the favicon files from the page head', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('href="/favicon.ico"', false)
        ->assertSee('href="/favicon.svg"', false)
        ->assertSee('href="/apple-touch-icon.png"', false);
});

it('uses the ex mark in the ensemblx colours', function () {
    $svg = file_get_contents(public_path('favicon.svg'));

    expect($svg)
        ->toContain('#c2410c')
        ->toContain('#fbf7f1');

    expect(getimagesize(public_path('apple-touch-icon.png')))
        ->sequence(fn ($width) => $width->toBe(180), fn ($height) => $height->toBe(180));

    expect(file_exists(public_path('favicon.ico')))->toBeTrue();
});
