<?php

namespace App\Support;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use Illuminate\Support\Collection;

/**
 * How often each person came, over the last so many days.
 *
 * An event counts when it is in the window, not cancelled, not a Social or
 * Other event, someone has ticked who came, and the person was invited.
 * Events from before the person joined don't count against them.
 */
class Attendance
{
    /**
     * The windows shown, in days.
     *
     * @var list<int>
     */
    public const WINDOWS = [30, 90, 180, 365];

    /**
     * Event types that count towards attendance.
     *
     * @return list<EventType>
     */
    public static function countedTypes(): array
    {
        return [EventType::Performance, EventType::Rehearsal, EventType::Meeting];
    }

    /**
     * For each membership id, then each window: how many events they came to
     * and how many counted.
     *
     * @param  Collection<int, Membership>  $memberships
     * @return array<int, array<int, array{came: int, counted: int}>>
     */
    public static function forEnsemble(Ensemble $ensemble, Collection $memberships): array
    {
        $today = now($ensemble->timezone)->startOfDay();
        $earliest = $today->copy()->subDays(max(self::WINDOWS));

        $events = Event::query()
            ->where('ensemble_id', $ensemble->id)
            ->where('status', '!=', EventStatus::Cancelled)
            ->whereIn('type', self::countedTypes())
            ->whereDate('date', '>=', $earliest->toDateString())
            ->whereDate('date', '<=', $today->toDateString())
            ->whereHas('attendees')
            ->with(['memberships', 'groups.memberships', 'attendees'])
            ->get();

        $results = [];

        foreach ($memberships as $membership) {
            $joined = $membership->created_at?->copy()->timezone($ensemble->timezone)->toDateString();

            foreach (self::WINDOWS as $days) {
                $results[$membership->id][$days] = ['came' => 0, 'counted' => 0];
            }

            foreach ($events as $event) {
                $date = $event->date->toDateString();

                if ($joined !== null && $date < $joined) {
                    continue;
                }

                $invited = $event->memberships->contains('id', $membership->id)
                    || $event->groups->contains(fn ($group) => $group->memberships->contains('id', $membership->id));

                if (! $invited) {
                    continue;
                }

                $came = $event->attendees->contains('id', $membership->id);

                foreach (self::WINDOWS as $days) {
                    if ($date >= $today->copy()->subDays($days)->toDateString()) {
                        $results[$membership->id][$days]['counted']++;
                        $results[$membership->id][$days]['came'] += $came ? 1 : 0;
                    }
                }
            }
        }

        return $results;
    }

    /**
     * A whole percentage, or null when no events counted.
     *
     * @param  array{came: int, counted: int}  $tally
     */
    public static function percent(array $tally): ?int
    {
        return $tally['counted'] === 0 ? null : (int) round($tally['came'] / $tally['counted'] * 100);
    }
}
