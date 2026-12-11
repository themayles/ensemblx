<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\EventAnswerRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Email the event, with personal yes and no buttons, to everyone it is for
 * who hasn't answered yet. Notes it in the activity log.
 */
class EmailEvent
{
    /**
     * The people who would get the email right now.
     *
     * @return Collection<int, Membership>
     */
    public function recipients(Event $event): Collection
    {
        $timezone = $event->ensemble->timezone;

        return $event->invitedMemberships()
            ->whereNotIn('id', $event->replies()->select('membership_id'))
            ->with('user')
            ->get()
            ->reject(fn (Membership $membership) => $membership->hasEnded($timezone))
            ->values();
    }

    /**
     * @return int How many people were emailed.
     */
    public function handle(Event $event, User $by): int
    {
        if ($event->isCancelled() || $event->isPast()) {
            throw ValidationException::withMessages([
                'email' => __('Cancelled and past events can\'t be emailed.'),
            ]);
        }

        $people = $this->recipients($event);

        foreach ($people as $membership) {
            $membership->user->notify(new EventAnswerRequest($event, $membership));
        }

        activity('events')
            ->performedOn($event)
            ->causedBy($by)
            ->event('emailed')
            ->withProperties(['membership_ids' => $people->modelKeys()])
            ->log('Emailed the event to '.$people->count().' '.($people->count() === 1 ? 'person' : 'people'));

        return $people->count();
    }
}
