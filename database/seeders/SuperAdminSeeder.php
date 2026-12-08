<?php

namespace Database\Seeders;

use App\Actions\Ensembles\CreateEnsemble;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the super admin's account on a local database from the
 * SUPER_ADMIN_* values in .env, with an ensemble of their own where they
 * are Admin, so "migrate:fresh --seed" never loses it. Safe to rerun: an
 * existing account keeps its password and ensembles. Refuses to run
 * anywhere but a local or testing environment.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(CreateEnsemble $createEnsemble): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('SuperAdminSeeder only runs in a local environment. Nothing was seeded.');

            return;
        }

        /** @var array{name: ?string, email: ?string, password: ?string, ensemble: ?string} $settings */
        $settings = config('app.super_admin');

        if (blank($settings['email']) || blank($settings['password'])) {
            $this->command?->warn('Set SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD in .env to seed the super admin.');

            return;
        }

        $user = User::firstOrCreate(
            ['email' => $settings['email']],
            [
                'name' => filled($settings['name']) ? $settings['name'] : 'Super Admin',
                'password' => $settings['password'],
            ],
        );

        $user->forceFill([
            'is_super_admin' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        if (! $user->ensembles()->exists()) {
            $createEnsemble->create($user, filled($settings['ensemble']) ? $settings['ensemble'] : 'My Ensemble');
        }

        $this->command?->info("Seeded the super admin {$user->email}.");
    }
}
