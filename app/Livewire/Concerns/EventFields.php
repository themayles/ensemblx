<?php

namespace App\Livewire\Concerns;

use App\Models\Ensemble;
use App\Models\Event;
use Illuminate\Validation\ValidationException;

/**
 * The boxes on the add and change event screens.
 */
trait EventFields
{
    public string $status = 'confirmed';

    public string $type = 'rehearsal';

    public string $title = '';

    public string $date = '';

    public string $arrive_time = '';

    public string $start_time = '';

    public string $finish_time = '';

    public string $place = '';

    public string $uniform = '';

    public string $notes = '';

    /** @var array<int, string> Group ids ticked. */
    public array $group_ids = [];

    /** @var array<int, string> Membership ids ticked, for people added on their own. */
    public array $membership_ids = [];

    protected function fillFromEvent(Event $event): void
    {
        $this->status = $event->status->value;
        $this->type = $event->type->value;
        $this->title = $event->title;
        $this->date = $event->date->toDateString();
        $this->arrive_time = $event->arrive_time !== null ? substr($event->arrive_time, 0, 5) : '';
        $this->start_time = substr($event->start_time, 0, 5);
        $this->finish_time = $event->finish_time !== null ? substr($event->finish_time, 0, 5) : '';
        $this->place = $event->place;
        $this->uniform = $event->uniform ?? '';
        $this->notes = $event->notes ?? '';
        $this->group_ids = $event->groups()->pluck('groups.id')->map(fn ($id) => (string) $id)->all();
        $this->membership_ids = $event->memberships()->pluck('ensemble_user.id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Check the boxes. An event has to be for at least one group or person.
     *
     * @return array<string, mixed>
     */
    protected function checkEvent(Ensemble $ensemble): array
    {
        $validated = $this->validate(Event::rules($ensemble), attributes: Event::attributes());

        if (($validated['group_ids'] ?? []) === [] && ($validated['membership_ids'] ?? []) === []) {
            throw ValidationException::withMessages([
                'group_ids' => __('Pick at least one group or person this event is for.'),
            ]);
        }

        return $validated;
    }
}
