<?php

namespace App\Actions\Events;

use App\Enums\EventAnswer;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save a person's yes or no for an event, and note it in the activity log.
 */
class AnswerEvent
{
    public function handle(Event $event, Membership $membership, EventAnswer $answer, ?User $by): EventReply
    {
        if (! $event->canBeAnsweredBy($membership)) {
            throw ValidationException::withMessages([
                'answer' => __('This event can\'t be answered any more.'),
            ]);
        }

        return DB::transaction(function () use ($event, $membership, $answer, $by) {
            $reply = EventReply::query()->firstOrNew([
                'event_id' => $event->id,
                'membership_id' => $membership->id,
            ]);

            $old = $reply->exists ? $reply->answer : null;

            if ($old === $answer) {
                return $reply;
            }

            $reply->answer = $answer;
            $reply->save();

            $log = activity('events')
                ->performedOn($event)
                ->event('answered')
                ->withProperties([
                    'membership_id' => $membership->id,
                    'user_id' => $membership->user_id,
                    'old' => $old?->value,
                    'answer' => $answer->value,
                ]);

            if ($by !== null) {
                $log->causedBy($by);
            }

            $log->log($answer === EventAnswer::Yes ? 'Said they\'ll be there' : 'Said they can\'t make it');

            return $reply;
        });
    }
}
