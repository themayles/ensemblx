<?php

use App\Http\Controllers\Ensembles\SwitchEnsembleController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::prefix('app')->middleware(['auth', 'verified'])->group(function () {
    Route::redirect('/', '/app/dashboard');

    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('ensembles/create', 'pages::ensembles.create')->name('ensembles.create');

    Route::post('ensembles/{ensemble}/switch', SwitchEnsembleController::class)->name('ensembles.switch');

    Route::prefix('ensembles/{ensemble}/admin')
        ->middleware('can:administer,ensemble')
        ->name('ensembles.admin.')
        ->group(function () {
            Route::livewire('/', 'pages::ensembles.admin.index')->name('index');

            Route::livewire('members', 'pages::ensembles.admin.members')->name('members');
            Route::livewire('members/invite', 'pages::ensembles.admin.invite')->name('members.invite');
            Route::livewire('members/{member}', 'pages::ensembles.admin.member')->whereNumber('member')->name('members.show');
        });

    Route::prefix('super-admin')
        ->middleware('can:super-admin')
        ->name('super-admin.')
        ->group(function () {
            Route::livewire('ensembles', 'pages::super-admin.ensembles')->name('ensembles');
            Route::livewire('members', 'pages::super-admin.members')->name('members');
        });
});

Route::livewire('invitations/{token}', 'pages::invitations.accept')->name('invitations.accept');

require __DIR__.'/settings.php';
