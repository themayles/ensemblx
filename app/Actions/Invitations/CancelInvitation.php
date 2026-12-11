<?php

namespace App\Actions\Invitations;

use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stop a pending invitation's link from working. The invitation stays in the history.
 */
class CancelInvitation
{
    public function cancel(Invitation $invitation, User $by): void
    {
        if ($invitation->status !== InvitationStatus::Pending) {
            return;
        }

        DB::transaction(function () use ($invitation, $by): void {
            $invitation->update(['status' => InvitationStatus::Cancelled]);

            activity('invitations')
                ->performedOn($invitation)
                ->causedBy($by)
                ->event('cancelled')
                ->withProperties(['ensemble_id' => $invitation->ensemble_id, 'email' => $invitation->email])
                ->log('Cancelled the invitation for '.$invitation->name);
        });
    }
}
