<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Save who came to an event, and note any change in the activity log.
 */
class MarkAttendance
{
    /**
     * @param  list<int>  $membershipIds  Ticked people. Anyone the event isn't for is ignored.
     * @return int How many came.
     */
    public function handle(Event $event, array $membershipIds, User $by): int
    {
        $allowed = $event->invitedMemberships()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $came = array_values(array_intersect(array_unique(array_map('intval', $membershipIds)), $allowed));
        sort($came);

        return DB::transaction(function () use ($event, $came, $by) {
            $before = $event->attendees()->pluck('ensemble_user.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            $event->attendees()->sync($came);

            if ($before !== $came) {
                activity('events')
                    ->performedOn($event)
                    ->causedBy($by)
                    ->event('attendance')
                    ->withProperties(['old' => $before, 'attributes' => $came])
                    ->log('Marked who came');
            }

            return count($came);
        });
    }
}
