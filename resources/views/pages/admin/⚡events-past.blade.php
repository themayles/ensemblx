<?php

use App\Models\Ensemble;
use App\Models\Event;
use App\Support\ReplyCounts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Past events')] class extends Component {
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
     * Every event before today, most recent first.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        return Event::past(Event::query()->where('ensemble_id', $this->ensemble->id), $this->ensemble->timezone)->get();
    }

    /**
     * Yes, no and no answer counts for each event.
     *
     * @return array<int, array{yes: int, no: int, waiting: int, came: int}>
     */
    #[Computed]
    public function replyCounts(): array
    {
        return ReplyCounts::forEvents($this->events);
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="events" subtab="admin.events.past" :heading="__('Past events')" :subheading="__('What people said, and how many came.')">
            @if ($this->events->isEmpty())
                <flux:text class="text-base" data-test="no-past-events">{{ __('No past events yet.') }}</flux:text>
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
                                    @if ($count['came'] > 0)
                                        <flux:badge size="sm" color="sky" data-test="count-came">{{ __(':count came', ['count' => $count['came']]) }}</flux:badge>
                                    @else
                                        <span class="text-zinc-400 dark:text-zinc-500" data-test="nobody-ticked">{{ __('Nobody ticked who came') }}</span>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-pages::admin.layout>
    @endif
</section>
