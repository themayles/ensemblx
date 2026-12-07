<?php

namespace App\Actions\Invitations;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcceptInvitation
{
    /**
     * Add the user to the invitation's ensemble at its security level,
     * then use up the invitation.
     */
    public function accept(Invitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user): void {
            $ensemble = $invitation->ensemble;

            if ($ensemble->secLevelOf($user) === null) {
                $ensemble->addMember($user, $invitation->seclevel);
            }

            $invitation->delete();
        });
    }

    /**
     * Create an account for someone new, from the invitation, and accept it.
     * Following the emailed link proves they own the address.
     */
    public function acceptAsNewUser(Invitation $invitation, string $password): User
    {
        return DB::transaction(function () use ($invitation, $password): User {
            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => $password,
            ]);

            $user->markEmailAsVerified();

            $this->accept($invitation, $user);

            return $user;
        });
    }
}
