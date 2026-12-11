<?php

namespace App\Actions\Invitations;

use App\Enums\InvitationStatus;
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
     * Make the invitation and email its link. When resending, that invitation
     * is updated and sent again with a fresh link. Otherwise, if the same email
     * already has a pending invitation to this ensemble, that one is.
     * Any other pending invitation to the same email is cancelled, so only
     * the newest link works. Only groups in this ensemble are kept;
     * All Members fills itself. Only a guest keeps a last day.
     *
     * @param  array<int, int>  $groupIds
     */
    public function send(Ensemble $ensemble, User $inviter, string $firstName, string $lastName, string $email, Role $role, array $groupIds = [], ?string $accessUntil = null, ?Invitation $resend = null): Invitation
    {
        if ($resend !== null && ($resend->ensemble_id !== $ensemble->id || $resend->status === InvitationStatus::Accepted)) {
            $resend = null;
        }

        $token = Str::random(40);
        $accessUntil = $role === Role::Guest && filled($accessUntil) ? $accessUntil : null;
        $email = Str::lower(trim($email));

        $invitation = DB::transaction(function () use ($ensemble, $inviter, $firstName, $lastName, $email, $role, $groupIds, $token, $resend, $accessUntil): Invitation {
            $invitation = $resend ?? Invitation::query()
                ->where('ensemble_id', $ensemble->id)
                ->where('email', $email)
                ->where('status', InvitationStatus::Pending)
                ->latest('id')
                ->first();

            $again = $invitation !== null;
            $invitation ??= new Invitation;
            $invitation->ensemble()->associate($ensemble);

            $invitation->fill([
                'invited_by' => $inviter->id,
                'first_name' => trim($firstName),
                'last_name' => trim($lastName),
                'email' => $email,
                'role' => $role,
                'access_until' => $accessUntil,
                'status' => InvitationStatus::Pending,
                'token' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(Invitation::VALID_DAYS),
            ])->save();

            $groupIds = $ensemble->groups()
                ->where('is_all_members', false)
                ->whereIn('id', $groupIds)
                ->pluck('id')
                ->all();

            $invitation->groups()->sync($groupIds);

            Invitation::query()
                ->where('ensemble_id', $ensemble->id)
                ->where('email', $email)
                ->where('status', InvitationStatus::Pending)
                ->whereKeyNot($invitation->id)
                ->update(['status' => InvitationStatus::Cancelled]);

            activity('invitations')
                ->performedOn($invitation)
                ->causedBy($inviter)
                ->event($again ? 'resent' : 'created')
                ->withProperties([
                    'ensemble_id' => $ensemble->id,
                    'first_name' => $invitation->first_name,
                    'last_name' => $invitation->last_name,
                    'email' => $email,
                    'role' => $role->value,
                    'access_until' => $accessUntil,
                    'group_ids' => $groupIds,
                ])
                ->log($again ? 'Invited '.$invitation->name.' again' : 'Invited '.$invitation->name);

            return $invitation;
        });

        Notification::route('mail', $email)->notify(new InvitedToEnsemble($invitation, $token));

        return $invitation;
    }
}
