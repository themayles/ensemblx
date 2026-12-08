<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Register a new person and the new ensemble they are starting.
     * They become the ensemble's admin.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'ensemble_name' => ['required', 'string', 'max:255'],
            'ensemble_type' => ['required', Rule::enum(EnsembleType::class)],
            'ensemble_type_other' => ['nullable', 'required_if:ensemble_type,'.EnsembleType::Other->value, 'string', 'max:255'],
            'town' => ['required', 'string', 'max:255'],
        ], attributes: [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
            'ensemble_name' => __('ensemble name'),
            'ensemble_type' => __('type of ensemble'),
            'ensemble_type_other' => __('kind of ensemble'),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $ensemble = Ensemble::create([
                'name' => $input['ensemble_name'],
                'type' => $input['ensemble_type'],
                'type_other' => $input['ensemble_type'] === EnsembleType::Other->value
                    ? $input['ensemble_type_other']
                    : null,
                'town' => $input['town'],
                'state' => 'VIC',
            ]);

            $membership = Membership::create([
                'ensemble_id' => $ensemble->id,
                'user_id' => $user->id,
                'role' => Role::Admin,
            ]);

            activity('registration')
                ->performedOn($user)
                ->causedBy($user)
                ->event('created')
                ->log('Registered');

            activity('registration')
                ->performedOn($ensemble)
                ->causedBy($user)
                ->event('created')
                ->withProperties([
                    'name' => $ensemble->name,
                    'type' => $ensemble->type->value,
                    'type_other' => $ensemble->type_other,
                    'town' => $ensemble->town,
                    'state' => $ensemble->state,
                ])
                ->log('Created the ensemble');

            activity('registration')
                ->performedOn($membership)
                ->causedBy($user)
                ->event('created')
                ->withProperties(['role' => Role::Admin->value])
                ->log('Became admin of the ensemble');

            return $user;
        });
    }
}
