<?php

namespace App\Models;

use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\EventType;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Something the ensemble is doing on a day: a performance, rehearsal and so on.
 * The date and times are the ensemble's local time, as typed.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property EventStatus $status
 * @property EventType $type
 * @property string $title
 * @property Carbon $date
 * @property string|null $arrive_time
 * @property string $start_time
 * @property string|null $finish_time
 * @property string $place
 * @property string|null $uniform
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ensemble $ensemble
 */
#[Fillable(['status', 'type', 'title', 'date', 'arrive_time', 'start_time', 'finish_time', 'place', 'uniform', 'notes'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EventStatus::class,
            'type' => EventType::class,
            'date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Ensemble, $this>
     */
    public function ensemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class);
    }

    /**
     * The groups this event is for. Everyone in them, now or later, sees it.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'event_group')->withTimestamps();
    }

    /**
     * People added to this event one by one.
     *
     * @return BelongsToMany<Membership, $this>
     */
    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'event_membership', 'event_id', 'membership_id')
            ->withTimestamps();
    }

    /**
     * Everyone's yes or no answers.
     *
     * @return HasMany<EventReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(EventReply::class);
    }

    /**
     * Everyone this event is for: people in its groups and people added on
     * their own, each once.
     *
     * @return Builder<Membership>
     */
    public function invitedMemberships(): Builder
    {
        $eventId = $this->id;

        return Membership::query()
            ->where('ensemble_id', $this->ensemble_id)
            ->where(function ($query) use ($eventId) {
                $query->whereIn('id', fn ($q) => $q->select('membership_id')->from('event_membership')->where('event_id', $eventId))
                    ->orWhereIn('id', fn ($q) => $q->select('group_membership.membership_id')
                        ->from('group_membership')
                        ->join('event_group', 'event_group.group_id', '=', 'group_membership.group_id')
                        ->where('event_group.event_id', $eventId));
            });
    }

    /**
     * Whether this person can give or change their answer: the event is for
     * them, not cancelled, and its day hasn't passed.
     */
    public function canBeAnsweredBy(Membership $membership): bool
    {
        return ! $this->isCancelled() && ! $this->isPast() && $this->isFor($membership);
    }

    /**
     * This person's answer, if they have given one.
     */
    public function answerOf(Membership $membership): ?EventAnswer
    {
        return $this->replies()->where('membership_id', $membership->id)->first()?->answer;
    }

    /**
     * The people an admin or moderator marked as having come.
     *
     * @return BelongsToMany<Membership, $this>
     */
    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'event_attendances', 'event_id', 'membership_id')
            ->withTimestamps();
    }

    /**
     * Who came can be marked from the event's day on, unless it was cancelled.
     */
    public function canMarkAttendance(): bool
    {
        return ! $this->isCancelled()
            && $this->date->toDateString() <= now($this->ensemble->timezone)->toDateString();
    }

    public function isCancelled(): bool
    {
        return $this->status === EventStatus::Cancelled;
    }

    /**
     * Whether the event's day is before today, in the ensemble's time zone.
     */
    public function isPast(): bool
    {
        return $this->date->toDateString() < now($this->ensemble->timezone)->toDateString();
    }

    /**
     * Whether this event is for this person: they are in one of its groups
     * or were added on their own.
     */
    public function isFor(Membership $membership): bool
    {
        return $this->memberships()->whereKey($membership->id)->exists()
            || $this->groups()->whereHas('memberships', fn ($query) => $query->whereKey($membership->id))->exists();
    }

    /**
     * A personal link that lets this person answer without logging in.
     * It stops working at the end of the event's day.
     */
    public function answerUrl(Membership $membership, EventAnswer $answer): string
    {
        $endOfDay = Carbon::parse($this->date->toDateString(), $this->ensemble->timezone)->endOfDay();

        return URL::temporarySignedRoute('events.answer', $endOfDay, [
            'event' => $this->id,
            'membership' => $membership->id,
            'answer' => $answer->value,
        ]);
    }

    /**
     * A Google Maps link that searches for the place.
     */
    public function mapUrl(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->place);
    }

    /**
     * The events in an ensemble that one person can see. Admins and moderators
     * see them all; everyone else sees the ones that are for them.
     *
     * @return Builder<Event>
     */
    public static function visibleTo(Membership $membership): Builder
    {
        $query = Event::query()->where('ensemble_id', $membership->ensemble_id);

        if ($membership->role->canEditEvents()) {
            return $query;
        }

        return self::forMembership($membership);
    }

    /**
     * The events that are for one person: through a group they are in, or
     * because they were added on their own.
     *
     * @return Builder<Event>
     */
    public static function forMembership(Membership $membership): Builder
    {
        return Event::query()
            ->where('ensemble_id', $membership->ensemble_id)
            ->where(function ($query) use ($membership) {
                $query->whereHas('memberships', fn ($q) => $q->whereKey($membership->id))
                    ->orWhereHas('groups.memberships', fn ($q) => $q->whereKey($membership->id));
            });
    }

    /**
     * Events from today on, soonest first.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public static function upcoming(Builder $query, string $timezone): Builder
    {
        return $query->whereDate('date', '>=', now($timezone)->toDateString())
            ->orderBy('date')
            ->orderBy('start_time');
    }

    /**
     * Events before today, most recent first.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public static function past(Builder $query, string $timezone): Builder
    {
        return $query->whereDate('date', '<', now($timezone)->toDateString())
            ->orderByDesc('date')
            ->orderByDesc('start_time');
    }

    /**
     * The rules for an event's details and who it is for.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Ensemble $ensemble): array
    {
        return [
            'status' => ['required', Rule::enum(EventStatus::class)],
            'type' => ['required', Rule::enum(EventType::class)],
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'arrive_time' => ['nullable', 'date_format:H:i', 'before_or_equal:start_time'],
            'start_time' => ['required', 'date_format:H:i'],
            'finish_time' => ['nullable', 'date_format:H:i'],
            'place' => ['required', 'string', 'max:255'],
            'uniform' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', Rule::exists('groups', 'id')->where('ensemble_id', $ensemble->id)],
            'membership_ids' => ['array'],
            'membership_ids.*' => ['integer', Rule::exists('ensemble_user', 'id')->where('ensemble_id', $ensemble->id)],
        ];
    }

    /**
     * Friendly names for the fields in error messages.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'status' => __('event status'),
            'type' => __('event type'),
            'title' => __('event title'),
            'date' => __('event date'),
            'arrive_time' => __('event arrival time'),
            'start_time' => __('event start time'),
            'finish_time' => __('event finish time'),
            'place' => __('event place'),
            'uniform' => __('event uniform'),
            'notes' => __('event notes'),
        ];
    }
}
