<?php

namespace App\Support;

use App\Enums\EventAnswer;
use App\Models\Event;
use App\Models\EventReply;
use Illuminate\Support\Collection;

/**
 * For each event: how many of the people it is for said yes, said no or
 * haven't answered, and how many were ticked as having come.
 */
class ReplyCounts
{
    /**
     * @param  Collection<int, Event>  $events
     * @return array<int, array{yes: int, no: int, waiting: int, came: int}>
     */
    public static function forEvents(Collection $events): array
    {
        $counts = [];

        foreach ($events as $event) {
            $invited = $event->invitedMemberships()->pluck('id');

            $answers = EventReply::query()
                ->where('event_id', $event->id)
                ->whereIn('membership_id', $invited)
                ->get()
                ->countBy(fn (EventReply $reply) => $reply->answer->value);

            $yes = $answers->get(EventAnswer::Yes->value, 0);
            $no = $answers->get(EventAnswer::No->value, 0);

            $counts[$event->id] = [
                'yes' => $yes,
                'no' => $no,
                'waiting' => $invited->count() - $yes - $no,
                'came' => $event->attendees()->count(),
            ];
        }

        return $counts;
    }
}
