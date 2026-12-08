<?php

namespace App\Providers;

use App\Models\Ensemble;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureSuperAdmin();
        $this->configureRouteBindings();
    }

    /**
     * Bind {ensemble} explicitly, so route middleware such as
     * can:administer,ensemble always receives the model.
     */
    protected function configureRouteBindings(): void
    {
        Route::model('ensemble', Ensemble::class);
    }

    /**
     * Super admins pass every authorization check. The super-admin ability
     * guards the super admin area, which nobody else may open.
     */
    protected function configureSuperAdmin(): void
    {
        Gate::before(fn (User $user): ?bool => $user->is_super_admin ? true : null);

        Gate::define('super-admin', fn (User $user): bool => $user->is_super_admin === true);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
