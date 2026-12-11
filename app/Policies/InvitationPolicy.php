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
     * Any invitation not yet accepted can be sent again: pending, cancelled or timed out.
     */
    public function resend(User $user, Invitation $invitation): bool
    {
        return $invitation->currentStatus() !== InvitationStatus::Accepted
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
