<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Impersonation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Support\PendingActivityLog;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The activity log keeps its hooks for the life of the process, so only add ours once.
     */
    protected static bool $markingImpersonation = false;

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

        // Only the person flagged as super admin may open the super admin section.
        Gate::define('super-admin', fn (User $user): bool => $user->is_super_admin === true);

        // Anything done while the super admin is signed in as someone else is
        // logged as done by the super admin, so nobody is blamed for it.
        if (self::$markingImpersonation) {
            return;
        }

        self::$markingImpersonation = true;

        PendingActivityLog::beforeLogging(function (ActivityContract $entry): void {
            $impersonator = Impersonation::impersonator();

            if ($impersonator === null || ! $entry instanceof Activity) {
                return;
            }

            $entry->properties = collect($entry->properties ?? [])
                ->put('impersonator_id', $impersonator->id)
                ->put('impersonator', $impersonator->name);
        });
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
