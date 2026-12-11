<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Event')] class extends Component {
    public Event $event;

    /**
     * Events open only inside the ensemble being looked at, and only for
     * people they are for, plus admins and moderators. Anyone else gets "not found".
     */
    public function mount(Event $event): void
    {
        abort_unless($event->ensemble_id === Auth::user()->currentEnsemble()?->id, 404);
        abort_unless(Gate::allows('view', $event), 404);

        $this->event = $event;
    }

    /**
     * The event's groups that this person is allowed to see, All Members first.
     *
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        $membership = Auth::user()->membershipOf($this->event->ensemble);

        if ($membership === null) {
            return new Collection;
        }

        return Group::visibleTo($membership)
            ->whereIn('id', $this->event->groups()->pluck('groups.id'))
            ->get();
    }

    /**
     * People added to the event on their own, A to Z.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return $this->event->ensemble->users()
            ->wherePivotIn('id', $this->event->memberships()->pluck('ensemble_user.id'))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-6">
    <div>
        <flux:link :href="route($event->isPast() ? 'events.past' : 'events')" variant="subtle" class="text-sm" wire:navigate data-test="back-to-events">
            {{ $event->isPast() ? __('Back to past events') : __('Back to events') }}
        </flux:link>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-wrap items-center gap-2">
                <flux:badge size="sm" color="zinc">{{ $event->type->label() }}</flux:badge>

                @if ($event->status === \App\Enums\EventStatus::Tbc)
                    <flux:badge size="sm" color="amber" data-test="tbc-badge">{{ __('TBC') }}</flux:badge>
                @elseif ($event->isCancelled())
                    <flux:badge size="sm" color="red" data-test="cancelled-badge">{{ __('Cancelled') }}</flux:badge>
                @else
                    <flux:badge size="sm" color="green" data-test="confirmed-badge">{{ __('Confirmed') }}</flux:badge>
                @endif
            </div>

            @can('update', $event)
                <flux:button :href="route('events.edit', $event)" variant="ghost" icon="pencil-square" wire:navigate data-test="edit-event-button">
                    {{ __('Change details') }}
                </flux:button>
            @endcan
        </div>

        <flux:heading size="xl" level="1" @class(['mt-4 text-xl! font-black! tracking-tight! sm:text-2xl!', 'line-through' => $event->isCancelled()]) data-test="event-title">
            {{ $event->title }}
        </flux:heading>

        @if ($event->isCancelled())
            <flux:text class="mt-2 text-base font-medium text-red-700! dark:text-red-400!" data-test="cancelled-note">{{ __('This event is cancelled. No need to come.') }}</flux:text>
        @endif

        <dl class="mt-8 space-y-5">
            <div>
                <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('When') }}</dt>
                <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100" data-test="event-when">
                    {{ $event->date->format('l j F Y') }}
                </dd>
                <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100" data-test="event-times">
                    @if ($event->arrive_time)
                        {{ __('Arrive :time', ['time' => \App\Models\Event::friendlyTime($event->arrive_time)]) }} ·
                    @endif
                    {{ __('Start :time', ['time' => \App\Models\Event::friendlyTime($event->start_time)]) }}
                    @if ($event->finish_time)
                        · {{ __('Finish :time', ['time' => \App\Models\Event::friendlyTime($event->finish_time)]) }}
                    @endif
                </dd>
            </div>

            <div>
                <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('Where') }}</dt>
                <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100">{{ $event->place }}</dd>
                <dd class="mt-1">
                    <flux:link :href="$event->mapUrl()" target="_blank" rel="noopener" class="text-sm" data-test="map-link">
                        {{ __('Open in Google Maps') }}
                    </flux:link>
                </dd>
            </div>

            @if ($event->uniform)
                <div>
                    <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('What to wear') }}</dt>
                    <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100" data-test="event-uniform">{{ $event->uniform }}</dd>
                </div>
            @endif

            @if ($event->notes)
                <div>
                    <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('Notes') }}</dt>
                    <dd class="mt-1 whitespace-pre-line text-base text-zinc-800 dark:text-zinc-100" data-test="event-notes">{{ $event->notes }}</dd>
                </div>
            @endif

            <div>
                <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('Who it\'s for') }}</dt>
                <dd class="mt-2 flex flex-wrap gap-2" data-test="event-for">
                    @foreach ($this->groups as $group)
                        <flux:badge size="sm" color="orange" icon="user-group" data-test="event-for-group">{{ $group->name }}</flux:badge>
                    @endforeach
                    @foreach ($this->people as $person)
                        <flux:badge size="sm" color="zinc" icon="user" data-test="event-for-person">{{ $person->name }}</flux:badge>
                    @endforeach
                </dd>
            </div>
        </dl>
    </div>
</div>
