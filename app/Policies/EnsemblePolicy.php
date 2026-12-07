<?php

namespace App\Policies;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;

/**
 * Super admins pass every check through Gate::before in AppServiceProvider.
 */
class EnsemblePolicy
{
    /**
     * Only someone who is Admin of at least one ensemble may create another.
     */
    public function create(User $user): bool
    {
        return $user->isAdminOfAnEnsemble();
    }

    /**
     * Only the ensemble's Admins and Moderators may use its Admin section.
     */
    public function administer(User $user, Ensemble $ensemble): bool
    {
        return in_array($ensemble->secLevelOf($user), [SecLevel::Admin, SecLevel::Moderator], true);
    }

    /**
     * Admins may give any security level; Moderators any except Admin.
     */
    public function assignSecLevel(User $user, Ensemble $ensemble, SecLevel $seclevel): bool
    {
        return match ($ensemble->secLevelOf($user)) {
            SecLevel::Admin => true,
            SecLevel::Moderator => $seclevel !== SecLevel::Admin,
            default => false,
        };
    }
}
