<?php

use App\Models\Ensemble;
use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Past events')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show what has already happened in the ensemble the person is looking at.
     * Someone in no ensemble goes home.
     */
    public function mount(): void
    {
        $this->ensemble = Auth::user()->currentEnsemble();

        if ($this->ensemble === null) {
            $this->redirectRoute('dashboard');
        }
    }

    /**
     * Events before today that this person can see, most recent first.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        $membership = $this->ensemble === null ? null : Auth::user()->membershipOf($this->ensemble);

        if ($membership === null) {
            return new Collection;
        }

        return Event::past(Event::visibleTo($membership), $this->ensemble->timezone)->get();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::events.layout :ensemble="$ensemble" tab="past">
            @if ($this->events->isEmpty())
                <div class="rounded-3xl border border-zinc-200/70 bg-white px-8 py-14 text-center shadow-sm dark:border-zinc-800 dark:bg-zinc-800" data-test="no-past-events">
                    <flux:heading size="lg" level="3" class="font-bold!">{{ __('No past events yet.') }}</flux:heading>
                    <flux:text class="mx-auto mt-2 max-w-md text-base">{{ __('Once an event\'s day has been and gone, you\'ll find it here.') }}</flux:text>
                </div>
            @else
                <div class="space-y-4" data-test="events-list">
                    @foreach ($this->events as $event)
                        @include('pages.events.card', ['event' => $event])
                    @endforeach
                </div>
            @endif
        </x-pages::events.layout>
    @endif
</section>
