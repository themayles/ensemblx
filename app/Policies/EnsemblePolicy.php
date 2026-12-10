<?php

namespace App\Policies;

use App\Models\Ensemble;
use App\Models\User;

/**
 * Who can see and change an ensemble's settings.
 *
 * Admins and moderators see them; only admins change them.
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
}
