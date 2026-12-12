<?php

namespace App\Actions;

use App\Enums\EnsembleType;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use App\Support\Maestro;
use Illuminate\Validation\Rule;

/**
 * Start a new ensemble, make the person who started it its admin,
 * and make it the ensemble they are looking at.
 * Used when someone registers and when a logged in person starts another ensemble.
 */
class CreateEnsemble
{
    /**
     * The rules for the ensemble's details.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'ensemble_name' => ['required', 'string', 'max:255'],
            'ensemble_type' => ['required', Rule::enum(EnsembleType::class)],
            'ensemble_type_other' => ['nullable', 'required_if:ensemble_type,'.EnsembleType::Other->value, 'string', 'max:255'],
            'town' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Friendly names for the fields in error messages.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'ensemble_name' => __('ensemble name'),
            'ensemble_type' => __('type of ensemble'),
            'ensemble_type_other' => __('kind of ensemble'),
        ];
    }

    /**
     * @param  array<string, mixed>  $input  Already validated against rules().
     */
    public function handle(User $user, array $input, string $logName): Ensemble
    {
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

        // Made after the admin joins, so it starts with them in it.
        $allMembers = Group::createAllMembersFor($ensemble);

        $user->switchEnsemble($ensemble);

        activity($logName)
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

        activity($logName)
            ->performedOn($membership)
            ->causedBy($user)
            ->event('created')
            ->withProperties(['role' => Role::Admin->value])
            ->log('Became admin of the ensemble');

        // The app starts this group by itself, so it is credited to Maestro.
        Maestro::claim(activity($logName)
            ->performedOn($allMembers)
            ->event('created')
            ->withProperties(['name' => $allMembers->name])
            ->log('Started the All Members group'));

        return $ensemble;
    }
}
