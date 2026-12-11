<?php

namespace App\Policies;

use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Models\User;

/**
 * Who can resend or cancel an invitation.
 *
 * Admins and moderators of the ensemble, for the roles they may give,
 * so moderators leave admin invitations to admins.
 */
class InvitationPolicy
{
    /**
     * Pending, cancelled and declined invitations can be sent again.
     */
    public function resend(User $user, Invitation $invitation): bool
    {
        return in_array($invitation->currentStatus(), [InvitationStatus::Pending, InvitationStatus::Cancelled, InvitationStatus::Declined], true)
            && $this->manages($user, $invitation);
    }

    /**
     * Only an invitation still waiting can be cancelled.
     */
    public function cancel(User $user, Invitation $invitation): bool
    {
        return $invitation->currentStatus() === InvitationStatus::Pending
            && $this->manages($user, $invitation);
    }

    private function manages(User $user, Invitation $invitation): bool
    {
        return $user->membershipOf($invitation->ensemble)?->role->canInviteAs($invitation->role) ?? false;
    }
}
