<?php

namespace App\Actions\Invitations;

use App\Enums\InvitationStatus;
use App\Enums\Role;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turn an invitation into a place in the ensemble.
 */
class AcceptInvitation
{
    /**
     * Add the person to the ensemble with the invited role and groups,
     * make it the ensemble they are looking at, then mark the invitation accepted.
     * Someone already in the ensemble keeps their place as it is.
     */
    public function accept(Invitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user): void {
            $ensemble = $invitation->ensemble;

            if ($user->membershipOf($ensemble) === null) {
                $membership = Membership::create([
                    'ensemble_id' => $ensemble->id,
                    'user_id' => $user->id,
                    'role' => $invitation->role,
                    'access_until' => $invitation->role === Role::Guest ? $invitation->access_until?->toDateString() : null,
                ]);

                // Groups deleted since the invitation went out are gone from this list by cascade.
                $groupIds = $invitation->groups()->where('is_all_members', false)->pluck('groups.id')->all();
                $membership->groups()->attach($groupIds);

                activity('invitations')
                    ->performedOn($membership)
                    ->causedBy($user)
                    ->event('accepted')
                    ->withProperties([
                        'ensemble_id' => $ensemble->id,
                        'invitation_id' => $invitation->id,
                        'invited_by' => $invitation->invited_by,
                        'role' => $invitation->role->value,
                        'access_until' => $invitation->access_until?->toDateString(),
                        'group_ids' => $groupIds,
                    ])
                    ->log('Joined the ensemble from an invitation');
            }

            $user->switchEnsemble($ensemble);

            $invitation->update(['status' => InvitationStatus::Accepted]);
        });
    }

    /**
     * Make an account for someone new from the invitation, and accept it.
     * Following the emailed link shows they own the address.
     */
    public function acceptAsNewUser(Invitation $invitation, string $firstName, string $lastName, string $password): User
    {
        return DB::transaction(function () use ($invitation, $firstName, $lastName, $password): User {
            $user = User::create([
                'first_name' => trim($firstName),
                'last_name' => trim($lastName),
                'email' => $invitation->email,
                'password' => $password,
            ]);

            $user->markEmailAsVerified();

            activity('registration')
                ->performedOn($user)
                ->causedBy($user)
                ->event('created')
                ->withProperties(['invitation_id' => $invitation->id])
                ->log('Registered from an invitation');

            $this->accept($invitation, $user);

            return $user;
        });
    }
}
