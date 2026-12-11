<?php

use App\Models\Ensemble;
use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Events')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show what is coming up in the ensemble the person is looking at.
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
     * Events from today on that this person can see, soonest first.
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

        return Event::upcoming(Event::visibleTo($membership), $this->ensemble->timezone)->get();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::events.layout :ensemble="$ensemble" tab="upcoming">
            @if ($this->events->isEmpty())
                <div class="rounded-3xl border border-zinc-200/70 bg-white px-8 py-14 text-center shadow-sm dark:border-zinc-800 dark:bg-zinc-800" data-test="no-events">
                    <flux:heading size="lg" level="3" class="font-bold!">{{ __('Nothing coming up yet.') }}</flux:heading>
                    <flux:text class="mx-auto mt-2 max-w-md text-base">
                        @can('create', [\App\Models\Event::class, $ensemble])
                            {{ __('Add a rehearsal, a gig or a get together, and everyone it\'s for will see it here.') }}
                        @else
                            {{ __('When something is planned for you, it will show up here.') }}
                        @endcan
                    </flux:text>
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
