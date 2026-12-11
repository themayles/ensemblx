<?php

namespace App\Actions\Events;

use App\Models\Ensemble;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Add a new event, or change one, with the groups and people it is for,
 * and note what happened in the activity log.
 */
class SaveEvent
{
    /**
     * @param  array<string, mixed>  $data  Validated with Event::rules().
     */
    public function handle(Ensemble $ensemble, ?Event $event, array $data, User $by): Event
    {
        $details = [
            'status' => $data['status'],
            'type' => $data['type'],
            'title' => $data['title'],
            'date' => $data['date'],
            'arrive_time' => filled($data['arrive_time'] ?? null) ? $data['arrive_time'] : null,
            'start_time' => $data['start_time'],
            'finish_time' => filled($data['finish_time'] ?? null) ? $data['finish_time'] : null,
            'place' => $data['place'],
            'uniform' => filled($data['uniform'] ?? null) ? $data['uniform'] : null,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ];

        $groupIds = array_values(array_unique(array_map('intval', (array) ($data['group_ids'] ?? []))));
        $membershipIds = array_values(array_unique(array_map('intval', (array) ($data['membership_ids'] ?? []))));

        return DB::transaction(function () use ($ensemble, $event, $details, $groupIds, $membershipIds, $by) {
            if ($event === null) {
                $event = new Event($details);
                $event->ensemble()->associate($ensemble);
                $event->save();
                $event->groups()->sync($groupIds);
                $event->memberships()->sync($membershipIds);

                activity('events')
                    ->performedOn($event)
                    ->causedBy($by)
                    ->event('created')
                    ->withProperties([
                        ...$this->snapshot($event),
                        'group_ids' => $groupIds,
                        'membership_ids' => $membershipIds,
                    ])
                    ->log('Added the event');

                return $event;
            }

            $oldGroupIds = $event->groups()->pluck('groups.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $oldMembershipIds = $event->memberships()->pluck('ensemble_user.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $before = $this->snapshot($event);

            $event->fill($details)->save();
            $event->groups()->sync($groupIds);
            $event->memberships()->sync($membershipIds);

            $after = $this->snapshot($event);
            $old = array_diff_assoc($before, $after);
            $new = array_diff_assoc($after, $before);

            sort($groupIds);
            sort($membershipIds);

            if ($groupIds !== $oldGroupIds) {
                $old['group_ids'] = $oldGroupIds;
                $new['group_ids'] = $groupIds;
            }

            if ($membershipIds !== $oldMembershipIds) {
                $old['membership_ids'] = $oldMembershipIds;
                $new['membership_ids'] = $membershipIds;
            }

            if ($new !== []) {
                $cancelled = ($new['status'] ?? null) === 'cancelled';

                activity('events')
                    ->performedOn($event)
                    ->causedBy($by)
                    ->event($cancelled ? 'cancelled' : 'updated')
                    ->withProperties(['old' => $old, 'attributes' => $new])
                    ->log($cancelled ? 'Cancelled the event' : 'Changed the event');
            }

            return $event;
        });
    }

    /**
     * The event's details as plain text, for the log and for spotting changes.
     *
     * @return array<string, string|null>
     */
    private function snapshot(Event $event): array
    {
        return [
            'status' => $event->status->value,
            'type' => $event->type->value,
            'title' => $event->title,
            'date' => $event->date->toDateString(),
            'arrive_time' => $event->arrive_time !== null ? substr($event->arrive_time, 0, 5) : null,
            'start_time' => substr($event->start_time, 0, 5),
            'finish_time' => $event->finish_time !== null ? substr($event->finish_time, 0, 5) : null,
            'place' => $event->place,
            'uniform' => $event->uniform,
            'notes' => $event->notes,
        ];
    }
}
