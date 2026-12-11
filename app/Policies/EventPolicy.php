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
 * Admins and moderators also tick who came. Only they see it.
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

    /**
     * Who said yes, who said no and who hasn't answered: seen by everyone
     * who can see the event.
     */
    public function viewAnswers(User $user, Event $event): bool
    {
        return $this->view($user, $event);
    }

    public function create(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canEditEvents() ?? false;
    }

    public function update(User $user, Event $event): bool
    {
        return $user->membershipOf($event->ensemble)?->role->canEditEvents() ?? false;
    }

    /**
     * Admins and moderators tick who came, from the event's day on.
     */
    public function markAttendance(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $event->canMarkAttendance();
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->membershipOf($event->ensemble)?->role->canDeleteEvents() ?? false;
    }
}
