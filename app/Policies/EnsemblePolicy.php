<?php

namespace App\Policies;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\User;

/**
 * Super admins pass every check through Gate::before in AppServiceProvider.
 * An inactive membership gives no rights in that ensemble.
 */
class EnsemblePolicy
{
    /**
     * Only the ensemble's Admins and Moderators may use its Admin section.
     */
    public function administer(User $user, Ensemble $ensemble): bool
    {
        return in_array($ensemble->activeSecLevelOf($user), [SecLevel::Admin, SecLevel::Moderator], true);
    }

    /**
     * Admins may give any security level; Moderators any except Admin.
     */
    public function assignSecLevel(User $user, Ensemble $ensemble, SecLevel $seclevel): bool
    {
        return match ($ensemble->activeSecLevelOf($user)) {
            SecLevel::Admin => true,
            SecLevel::Moderator => $seclevel !== SecLevel::Admin,
            default => false,
        };
    }

    /**
     * Admins may manage any member; Moderators any member who is not an Admin.
     */
    public function manageMember(User $user, Ensemble $ensemble, User $member): bool
    {
        return match ($ensemble->activeSecLevelOf($user)) {
            SecLevel::Admin => true,
            SecLevel::Moderator => $ensemble->secLevelOf($member) !== SecLevel::Admin,
            default => false,
        };
    }
}
