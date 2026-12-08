<?php

namespace App\Policies;

use App\Enums\Role;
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
        return in_array($ensemble->activeRoleOf($user), [Role::Admin, Role::Moderator], true);
    }

    /**
     * Admins may give any role; Moderators any except Admin.
     */
    public function assignRole(User $user, Ensemble $ensemble, Role $role): bool
    {
        return match ($ensemble->activeRoleOf($user)) {
            Role::Admin => true,
            Role::Moderator => $role !== Role::Admin,
            default => false,
        };
    }

    /**
     * Admins may manage any member; Moderators any member who is not an Admin.
     * Nobody may manage the super admin's membership but the super admin,
     * who passes through Gate::before.
     */
    public function manageMember(User $user, Ensemble $ensemble, User $member): bool
    {
        if ($member->is_super_admin) {
            return false;
        }

        return match ($ensemble->activeRoleOf($user)) {
            Role::Admin => true,
            Role::Moderator => $ensemble->roleOf($member) !== Role::Admin,
            default => false,
        };
    }
}
