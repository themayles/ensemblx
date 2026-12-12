<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\ShowOwnProfileController;
use App\Http\Controllers\SwitchEnsembleController;
use Illuminate\Support\Facades\Route;

// The root is kept for a future public website.
Route::view('/', 'welcome')->name('home');

// The link in an invitation email. Works logged in or not.
Route::livewire('invitations/{token}', 'pages::invitations.accept')->name('invitations.accept');

// The personal yes or no link in an event email. No login needed.
Route::livewire('events/{event}/answer/{membership}/{answer}', 'pages::events.answer')
    ->whereNumber(['event', 'membership'])
    ->whereIn('answer', ['yes', 'no'])
    ->middleware('signed')
    ->name('events.answer');

// Everything you see once logged in lives under /app.
Route::prefix('app')->group(function () {
    Route::redirect('/', '/app/dashboard');

    // The super admin, signed in as someone else, goes back to their own account.
    Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonate.stop');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::livewire('ensembles/create', 'pages::ensembles.create')->name('ensembles.create');
        Route::post('ensembles/{ensemble}/switch', SwitchEnsembleController::class)->name('ensembles.switch');

        // Your profile, which is different in each ensemble you belong to.
        Route::get('profile', ShowOwnProfileController::class)->name('member-profile');
        Route::livewire('profile/edit', 'pages::profile.edit')->name('member-profile.edit');

        // The Ensemble section: the ensemble the person is looking at right now.
        Route::redirect('ensemble', '/app/ensemble/overview')->name('ensemble');
        Route::livewire('ensemble/overview', 'pages::ensemble.overview')->name('ensemble.overview');
        Route::livewire('ensemble/members', 'pages::ensemble.members')->name('ensemble.members');
        Route::livewire('ensemble/members/{membership}', 'pages::ensemble.member')->whereNumber('membership')->name('ensemble.members.show');
        Route::livewire('ensemble/settings', 'pages::ensemble.settings')->name('ensemble.settings');
        Route::livewire('ensemble/groups', 'pages::ensemble.groups.index')->name('ensemble.groups');
        Route::livewire('ensemble/groups/create', 'pages::ensemble.groups.create')->name('ensemble.groups.create');
        Route::livewire('ensemble/groups/{group}', 'pages::ensemble.groups.show')->name('ensemble.groups.show');
        Route::livewire('ensemble/groups/{group}/edit', 'pages::ensemble.groups.edit')->name('ensemble.groups.edit');
        Route::livewire('ensemble/quotes', 'pages::ensemble.quotes.index')->name('ensemble.quotes');
        Route::livewire('ensemble/quotes/create', 'pages::ensemble.quotes.create')->name('ensemble.quotes.create');

        // Events in the ensemble being looked at: coming up, past, and each one.
        Route::livewire('events', 'pages::events.index')->name('events');
        Route::livewire('events/past', 'pages::events.past')->name('events.past');
        Route::livewire('events/create', 'pages::events.create')->name('events.create');
        Route::livewire('events/{event}', 'pages::events.show')->whereNumber('event')->name('events.show');
        Route::livewire('events/{event}/edit', 'pages::events.edit')->whereNumber('event')->name('events.edit');

        // The ensemble admin section, for admins and moderators of the ensemble being looked at.
        Route::livewire('admin', 'pages::admin.overview')->name('admin');
        Route::livewire('admin/members', 'pages::admin.members')->name('admin.members');
        Route::livewire('admin/members/instruments', 'pages::admin.instruments')->name('admin.instruments');
        Route::livewire('admin/members/birthdays', 'pages::admin.birthdays')->name('admin.birthdays');
        Route::livewire('admin/members/invitations', 'pages::admin.invitations')->name('admin.invitations');
        Route::livewire('admin/members/invite', 'pages::admin.invite')->name('admin.invite');
        Route::livewire('admin/members/{membership}', 'pages::admin.member')->whereNumber('membership')->name('admin.member');
        Route::livewire('admin/events', 'pages::admin.events')->name('admin.events');
        Route::livewire('admin/events/past', 'pages::admin.events-past')->name('admin.events.past');
        Route::livewire('admin/notes', 'pages::admin.notes.index')->name('admin.notes');
        Route::livewire('admin/notes/create', 'pages::admin.notes.create')->name('admin.notes.create');
        Route::livewire('admin/notes/{note}', 'pages::admin.notes.show')->whereNumber('note')->name('admin.notes.show');
        Route::livewire('admin/notes/{note}/edit', 'pages::admin.notes.edit')->whereNumber('note')->name('admin.notes.edit');

        // The super admin section: only for the person flagged as super admin. Look only, no changes,
        // apart from signing in as a member to see and do what they can.
        Route::middleware('can:super-admin')->prefix('super-admin')->name('super-admin.')->group(function () {
            Route::redirect('/', '/app/super-admin/ensembles')->name('home');
            Route::livewire('ensembles', 'pages::super-admin.ensembles.index')->name('ensembles');
            Route::livewire('ensembles/{ensemble}', 'pages::super-admin.ensembles.show')->name('ensembles.show');
            Route::post('ensembles/{ensemble}/impersonate/{user}', [ImpersonationController::class, 'start'])->name('impersonate');
            Route::livewire('activity', 'pages::super-admin.activity')->name('activity');
            Route::livewire('words', 'pages::super-admin.words')->name('words');
            Route::livewire('phrases', 'pages::super-admin.phrases')->name('phrases');
        });
    });

    require __DIR__.'/settings.php';
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
