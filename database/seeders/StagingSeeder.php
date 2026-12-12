<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Everything a freshly reset staging site needs: the super admin's account
 * and ensemble, then the sample ensembles. Never runs in production.
 *
 * php artisan db:seed --class=StagingSeeder
 */
class StagingSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The staging seeder never runs in production.');
        }

        $this->call([
            SuperAdminSeeder::class,
            SampleEnsemblesSeeder::class,
        ]);
    }
}
