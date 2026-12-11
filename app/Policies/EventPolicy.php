<?php

namespace App\Policies;

use App\Models\Ensemble;
use App\Models\Event;
use App\Models\User;

/**
 * Who can do what with an ensemble's events.
 *
 * Admins and moderators see every event, add them and change them,
 * including setting one to Cancelled. Only admins delete events.
 * Everyone else sees the events that are for them, through a group
 * they are in or because they were added on their own.
 */
class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        $membership = $user->membershipOf($event->ensemble);

        if ($membership === null) {
            return false;
        }

        return $membership->role->canEditEvents() || $event->isFor($membership);
    }

    public function create(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canEditEvents() ?? false;
    }

    public function update(User $user, Event $event): bool
    {
        return $user->membershipOf($event->ensemble)?->role->canEditEvents() ?? false;
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->membershipOf($event->ensemble)?->role->canDeleteEvents() ?? false;
    }
}
