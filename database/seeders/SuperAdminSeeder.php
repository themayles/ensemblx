<?php

namespace Database\Seeders;

use App\Actions\CreateEnsemble;
use App\Enums\EnsembleType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Makes the super admin's account and their ensemble on a fresh database,
 * from the SUPER_ADMIN_* settings in .env. They become its admin.
 *
 * If the account is already there it is left as it is (password included),
 * apart from making sure it is the super admin.
 *
 * php artisan db:seed --class=SuperAdminSeeder
 */
class SuperAdminSeeder extends Seeder
{
    public function run(CreateEnsemble $createEnsemble): void
    {
        /** @var array<string, string|null> $settings */
        $settings = config('app.super_admin');

        $missing = array_keys(array_filter($settings, fn (?string $value) => blank($value)));

        if ($missing !== []) {
            throw new InvalidArgumentException('Add these to .env first: '.implode(', ', array_map(fn (string $key) => 'SUPER_ADMIN_'.Str::upper($key), $missing)).'.');
        }

        $type = $this->typeFor((string) $settings['ensemble_type']);
        $email = (string) $settings['email'];
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            if (! $user->is_super_admin) {
                $this->makeSuperAdmin($user);
            }

            $this->say("{$user->name} is already here, so nothing else changed.");

            return;
        }

        $user = new User([
            'first_name' => $settings['first_name'],
            'last_name' => $settings['last_name'],
            'email' => $email,
            'password' => $settings['password'],
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->makeSuperAdmin($user);

        $ensemble = $createEnsemble->handle($user, [
            'ensemble_name' => $settings['ensemble'],
            'ensemble_type' => $type->value,
            'ensemble_type_other' => null,
            'town' => $settings['town'],
        ], 'ensembles');

        $this->say("Made {$user->name} ({$email}), the super admin and admin of {$ensemble->name}.");
    }

    /**
     * The ensemble type, by its name (Concert Band) or its stored word (concert_band).
     */
    private function typeFor(string $value): EnsembleType
    {
        foreach (EnsembleType::cases() as $type) {
            if ($type !== EnsembleType::Other && in_array(Str::lower($value), [Str::lower($type->label()), $type->value], true)) {
                return $type;
            }
        }

        throw new InvalidArgumentException("SUPER_ADMIN_ENSEMBLE_TYPE \"{$value}\" is not an ensemble type, such as Concert Band.");
    }

    private function makeSuperAdmin(User $user): void
    {
        $user->forceFill(['is_super_admin' => true])->save();

        activity('super-admin')
            ->performedOn($user)
            ->log('Became super admin');
    }

    private function say(string $message): void
    {
        if (isset($this->command)) {
            $this->command->info($message);
        }
    }
}
