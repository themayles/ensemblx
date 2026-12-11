<?php

use App\Enums\EventAnswer;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Events')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Only admins and moderators of the ensemble being looked at get in.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);

        $this->ensemble = $ensemble;
    }

    /**
     * Every event from today on, soonest first.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        return Event::upcoming(Event::query()->where('ensemble_id', $this->ensemble->id), $this->ensemble->timezone)->get();
    }

    /**
     * For each event, how many of the people it is for said yes, said no, or haven't answered.
     *
     * @return array<int, array{yes: int, no: int, waiting: int}>
     */
    #[Computed]
    public function replyCounts(): array
    {
        $counts = [];

        foreach ($this->events as $event) {
            $invited = $event->invitedMemberships()->pluck('id');

            $answers = EventReply::query()
                ->where('event_id', $event->id)
                ->whereIn('membership_id', $invited)
                ->get()
                ->countBy(fn (EventReply $reply) => $reply->answer->value);

            $yes = $answers->get(EventAnswer::Yes->value, 0);
            $no = $answers->get(EventAnswer::No->value, 0);

            $counts[$event->id] = ['yes' => $yes, 'no' => $no, 'waiting' => $invited->count() - $yes - $no];
        }

        return $counts;
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="events" :heading="__('Coming up')" :subheading="__('Who has answered for each event.')">
            <x-slot:action>
                <flux:button :href="route('events.create')" variant="primary" icon="plus" wire:navigate data-test="add-event-button">
                    {{ __('Add an event') }}
                </flux:button>
            </x-slot:action>

            @if ($this->events->isEmpty())
                <flux:text class="text-base" data-test="no-events">{{ __('Nothing coming up. Add an event and you\'ll see who\'s coming here.') }}</flux:text>
            @else
                <ul class="divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="admin-events">
                    @foreach ($this->events as $event)
                        @php($count = $this->replyCounts[$event->id])
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-4" wire:key="event-{{ $event->id }}" data-test="admin-event">
                            <div class="min-w-0">
                                <a href="{{ route('events.show', $event) }}" wire:navigate @class(['text-sm font-semibold text-zinc-800 hover:underline underline-offset-4 dark:text-white', 'line-through opacity-70' => $event->isCancelled()])>{{ $event->title }}</a>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ \App\Support\Display::date($event->date) }}, {{ \App\Support\Display::time($event->start_time) }} · {{ $event->type->label() }}
                                </div>
                            </div>

                            @if ($event->isCancelled())
                                <flux:badge size="sm" color="red" data-test="cancelled-badge">{{ __('Cancelled') }}</flux:badge>
                            @else
                                <div class="flex items-center gap-2 text-xs tabular-nums" data-test="reply-counts">
                                    <flux:badge size="sm" color="green" data-test="count-yes">{{ __(':count yes', ['count' => $count['yes']]) }}</flux:badge>
                                    <flux:badge size="sm" color="zinc" data-test="count-no">{{ __(':count no', ['count' => $count['no']]) }}</flux:badge>
                                    <flux:badge size="sm" color="amber" data-test="count-waiting">{{ __(':count no answer', ['count' => $count['waiting']]) }}</flux:badge>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-pages::admin.layout>
    @endif
</section>
