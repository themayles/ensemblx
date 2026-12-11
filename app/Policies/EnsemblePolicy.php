<?php

namespace App\Policies;

use App\Models\Ensemble;
use App\Models\User;

/**
 * Who can see and change an ensemble's settings.
 *
 * Admins and moderators see them; only admins change them.
 * Admins and moderators invite people to join.
 * Admins and moderators see the ensemble admin section.
 */
class EnsemblePolicy
{
    public function viewSettings(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canViewSettings() ?? false;
    }

    public function updateSettings(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canEditSettings() ?? false;
    }

    public function invite(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canInvite() ?? false;
    }

    public function viewAdmin(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canViewAdmin() ?? false;
    }
}
