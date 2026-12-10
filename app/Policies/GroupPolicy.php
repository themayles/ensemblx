<?php

namespace App\Policies;

use App\Models\Ensemble;
use App\Models\Group;
use App\Models\User;

/**
 * Who can do what with an ensemble's groups.
 *
 * Everyone in the ensemble sees public groups. Groups that are not public
 * are seen only by admins, moderators and the people in that group.
 * Admins and moderators start and change groups; only admins delete them.
 * The All Members group looks after itself, so nobody changes or deletes it.
 */
class GroupPolicy
{
    public function view(User $user, Group $group): bool
    {
        $membership = $user->membershipOf($group->ensemble);

        if ($membership === null) {
            return false;
        }

        return $group->is_public
            || $membership->role->canEditGroups()
            || $group->memberships()->whereKey($membership->id)->exists();
    }

    public function create(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canEditGroups() ?? false;
    }

    public function update(User $user, Group $group): bool
    {
        if ($group->is_all_members) {
            return false;
        }

        return $user->membershipOf($group->ensemble)?->role->canEditGroups() ?? false;
    }

    public function delete(User $user, Group $group): bool
    {
        if ($group->is_all_members) {
            return false;
        }

        return $user->membershipOf($group->ensemble)?->role->canDeleteGroups() ?? false;
    }
}
