<?php

namespace App\Actions\Invitations;

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitedToEnsemble;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Invite someone to join an ensemble by email.
 */
class SendInvitation
{
    /**
     * Make the invitation and email its link. An earlier invitation to the
     * same email for the same ensemble is replaced, so only the newest link works.
     * Only groups in this ensemble are kept; All Members fills itself.
     *
     * @param  array<int, int>  $groupIds
     */
    public function send(Ensemble $ensemble, User $inviter, string $firstName, string $lastName, string $email, Role $role, array $groupIds = []): Invitation
    {
        $token = Str::random(40);
        $email = Str::lower(trim($email));

        $invitation = DB::transaction(function () use ($ensemble, $inviter, $firstName, $lastName, $email, $role, $groupIds, $token): Invitation {
            $replaced = Invitation::query()
                ->where('ensemble_id', $ensemble->id)
                ->where('email', $email)
                ->get();

            $replaced->each->delete();

            $invitation = Invitation::create([
                'ensemble_id' => $ensemble->id,
                'invited_by' => $inviter->id,
                'first_name' => trim($firstName),
                'last_name' => trim($lastName),
                'email' => $email,
                'role' => $role,
                'token' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(Invitation::VALID_DAYS),
            ]);

            $groupIds = $ensemble->groups()
                ->where('is_all_members', false)
                ->whereIn('id', $groupIds)
                ->pluck('id')
                ->all();

            $invitation->groups()->attach($groupIds);

            activity('invitations')
                ->performedOn($invitation)
                ->causedBy($inviter)
                ->event($replaced->isEmpty() ? 'created' : 'resent')
                ->withProperties([
                    'ensemble_id' => $ensemble->id,
                    'first_name' => $invitation->first_name,
                    'last_name' => $invitation->last_name,
                    'email' => $email,
                    'role' => $role->value,
                    'group_ids' => $groupIds,
                ])
                ->log($replaced->isEmpty() ? 'Invited '.$invitation->name : 'Invited '.$invitation->name.' again');

            return $invitation;
        });

        Notification::route('mail', $email)->notify(new InvitedToEnsemble($invitation, $token));

        return $invitation;
    }
}
