<?php

namespace App\Actions\Fortify;

use App\Actions\CreateEnsemble;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
            ...CreateEnsemble::rules(),
        ], attributes: [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
            ...CreateEnsemble::attributes(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            activity('registration')
                ->performedOn($user)
                ->causedBy($user)
                ->event('created')
                ->log('Registered');

            (new CreateEnsemble)->handle($user, $input, 'registration');

            return $user;
        });
    }
}
