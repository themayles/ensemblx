<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ensemblx:super-admin {email}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("Nobody has signed up with {$email}.");

        return 1;
    }

    if ($user->is_super_admin) {
        $this->info("{$user->name} is already the super admin.");

        return 0;
    }

    $user->forceFill(['is_super_admin' => true])->save();

    activity('super-admin')
        ->performedOn($user)
        ->log('Became super admin');

    $this->info("{$user->name} is now the super admin.");

    return 0;
})->purpose('Make the person with this email the super admin');
