<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// The root is kept for a future public website.
Route::view('/', 'welcome')->name('home');

// Everything you see once logged in lives under /app.
Route::prefix('app')->group(function () {
    Route::redirect('/', '/app/dashboard');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::livewire('ensembles/create', 'pages::ensembles.create')->name('ensembles.create');
    });

    require __DIR__.'/settings.php';
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
