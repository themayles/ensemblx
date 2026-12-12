<?php

namespace App\Support;

use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Note;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Recent things that happened in one ensemble, written for people to read.
 */
class ActivityFeed
{
    /**
     * The latest entries about this ensemble, newest first, each as a sentence and a time.
     *
     * @return Collection<int, array{sentence: string, at: Carbon|null}>
     */
    public static function recent(Ensemble $ensemble, int $limit = 10): Collection
    {
        $subjects = [
            Ensemble::class => [$ensemble->id],
            Group::class => $ensemble->groups()->pluck('id')->all(),
            Event::class => Event::where('ensemble_id', $ensemble->id)->pluck('id')->all(),
            Membership::class => Membership::where('ensemble_id', $ensemble->id)->pluck('id')->all(),
            Invitation::class => $ensemble->invitations()->pluck('id')->all(),
            Note::class => $ensemble->notes()->pluck('id')->all(),
        ];

        return Activity::query()
            ->where(function (Builder $query) use ($subjects) {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn (Builder $q) => $q->where('subject_type', (new $type)->getMorphClass())->whereIn('subject_id', $ids));
                }
            })
            // Things the app does by itself are credited to Maestro. Starting the All Members group shows;
            // keeping it up to date as people come and go is left out, as it would crowd the list.
            ->where(fn (Builder $query) => $query->whereNotNull('causer_id')
                ->orWhere(fn (Builder $q) => $q->where('subject_type', (new Group)->getMorphClass())->where('event', 'created')))
            ->whereNot(fn (Builder $q) => $q->where('subject_type', (new Membership)->getMorphClass())->where('event', 'created'))
            ->with([
                'causer',
                'subject' => fn (MorphTo $morphTo) => $morphTo->morphWith([Membership::class => ['user']]),
            ])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Activity $entry) => ['sentence' => self::sentence($entry, $ensemble), 'at' => $entry->created_at]);
    }

    /**
     * One entry in plain words, such as "Jo added the event Christmas concert".
     */
    public static function sentence(Activity $entry, Ensemble $ensemble): string
    {
        // No one behind it means the app did it (Maestro); a person since deleted is just "Someone".
        $who = match (true) {
            $entry->causer instanceof User => $entry->causer->first_name,
            $entry->causer_id === null => Maestro::NAME,
            default => __('Someone'),
        };
        $subject = $entry->subject;

        $what = match (true) {
            $subject instanceof Event => match ($entry->event) {
                'created' => __('added the event :title', ['title' => $subject->title]),
                'cancelled' => __('cancelled :title', ['title' => $subject->title]),
                'answered' => ($entry->properties['answer'] ?? null) === 'yes'
                    ? __('said yes to :title', ['title' => $subject->title])
                    : __('said no to :title', ['title' => $subject->title]),
                'emailed' => __('emailed people about :title', ['title' => $subject->title]),
                'attendance' => __('ticked who came to :title', ['title' => $subject->title]),
                default => __('changed :title', ['title' => $subject->title]),
            },
            $subject instanceof Invitation => match ($entry->event) {
                'resent' => __('invited :name again', ['name' => $subject->name]),
                'cancelled' => __('cancelled the invitation for :name', ['name' => $subject->name]),
                default => __('invited :name', ['name' => $subject->name]),
            },
            $subject instanceof Membership => match ($entry->event) {
                'accepted' => __('joined the :ensemble', ['ensemble' => $ensemble->word()]),
                default => __('updated their profile'),
            },
            $subject instanceof Group => match ($entry->event) {
                'created' => __('started the group :name', ['name' => $subject->name]),
                'member-added', 'member-removed' => lcfirst((string) $entry->description).' '.$subject->name,
                default => __('changed the group :name', ['name' => $subject->name]),
            },
            $subject instanceof Note => match ($entry->event) {
                'created' => __('wrote a note: :title', ['title' => $subject->title]),
                'pinned' => __('pinned the note :title', ['title' => $subject->title]),
                'unpinned' => __('unpinned the note :title', ['title' => $subject->title]),
                default => __('changed the note :title', ['title' => $subject->title]),
            },
            $subject instanceof Ensemble => $entry->event === 'created'
                ? __('started :name', ['name' => $subject->name])
                : __('changed the :ensemble settings', ['ensemble' => $ensemble->word()]),
            default => lcfirst((string) $entry->description),
        };

        return $who.' '.$what;
    }
}
