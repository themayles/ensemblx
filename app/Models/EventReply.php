<?php

namespace App\Models;

use App\Enums\EventAnswer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person's yes or no for one event.
 *
 * @property int $id
 * @property int $event_id
 * @property int $membership_id
 * @property EventAnswer $answer
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read Membership $membership
 */
#[Fillable(['event_id', 'membership_id', 'answer'])]
class EventReply extends Model
{
    protected $table = 'event_answers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answer' => EventAnswer::class,
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
