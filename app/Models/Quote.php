<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Something funny someone in an ensemble said, kept for everyone to enjoy.
 * Said by a member of the ensemble, or by someone outside the app, typed in.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property string $body
 * @property int|null $said_by_membership_id
 * @property string $said_by_name
 * @property int|null $event_id
 * @property Carbon|null $said_on
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ensemble $ensemble
 * @property-read Membership|null $saidBy
 * @property-read Event|null $event
 * @property-read User|null $author
 */
#[Fillable(['body', 'said_by_membership_id', 'said_by_name', 'event_id', 'said_on'])]
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'said_on' => 'date',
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
     * The member who said it, when it was someone in the ensemble.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'said_by_membership_id');
    }

    /**
     * The event it was said at, if one was picked.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Who added it.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The name to show: the member's name as it is now, or the name typed in.
     */
    public function speakerName(): string
    {
        return $this->saidBy?->user->name ?? $this->said_by_name;
    }

    /**
     * The day it was said: the event's day, or the date typed in.
     */
    public function day(): ?CarbonInterface
    {
        return $this->event !== null ? $this->event->date : $this->said_on;
    }

    /**
     * The rules for a new quote. "said_by" is a membership id, or "other"
     * for someone outside the app, whose name then goes in "said_by_name".
     *
     * @param  list<int>  $eventIds  the events this person may pick
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Ensemble $ensemble, array $eventIds): array
    {
        return [
            'body' => ['required', 'string', 'max:1000'],
            'said_by' => ['required', Rule::in(['other', ...Membership::where('ensemble_id', $ensemble->id)->pluck('id')->map(fn ($id) => (string) $id)->all()])],
            'said_by_name' => ['required_if:said_by,other', 'nullable', 'string', 'max:255'],
            'event_id' => ['nullable', 'integer', Rule::in($eventIds)],
            'said_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now($ensemble->timezone)->toDateString()],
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
            'body' => __('quote'),
            'said_by' => __('who said it'),
            'said_by_name' => __('their name'),
            'event_id' => __('event'),
            'said_on' => __('date'),
        ];
    }
}
