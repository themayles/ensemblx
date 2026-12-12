<?php

use App\Models\Ensemble;
use App\Models\Quote;
use App\Support\Display;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Quotes')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show the quotes of the ensemble the person is looking at.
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
     * Every quote in the ensemble, newest first.
     *
     * @return Collection<int, Quote>
     */
    #[Computed]
    public function quotes(): Collection
    {
        if ($this->ensemble === null) {
            return new Collection;
        }

        return $this->ensemble->quotes()
            ->with(['saidBy.user', 'event', 'ensemble'])
            ->latest()
            ->orderByDesc('id')
            ->get();
    }

    public function delete(int $quoteId): void
    {
        $quote = Quote::query()->where('ensemble_id', $this->ensemble?->id)->findOrFail($quoteId);

        Gate::authorize('delete', $quote);

        DB::transaction(function () use ($quote) {
            activity('quotes')
                ->performedOn($quote)
                ->causedBy(Auth::user())
                ->event('deleted')
                ->withProperties($quote->only(['ensemble_id', 'body', 'said_by_membership_id', 'said_by_name', 'event_id', 'said_on', 'created_by']))
                ->log('Removed a quote');

            $quote->delete();
        });

        unset($this->quotes);
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="quotes" :heading="__('Quotes')" :subheading="__('Funny things people in the :ensemble have said.', ['ensemble' => $ensemble->word()])">
            <x-slot:action>
                @can('create', [\App\Models\Quote::class, $ensemble])
                    <flux:button :href="route('ensemble.quotes.create')" variant="primary" icon="plus" wire:navigate data-test="new-quote-button">
                        {{ __('Add a quote') }}
                    </flux:button>
                @endcan
            </x-slot:action>

            @if ($this->quotes->isEmpty())
                <div class="py-10 text-center" data-test="no-quotes">
                    <flux:heading size="lg" level="3" class="font-bold!">{{ __('No quotes yet.') }}</flux:heading>
                    <flux:text class="mx-auto mt-2 max-w-md text-base">
                        @can('create', [\App\Models\Quote::class, $ensemble])
                            {{ __('Someone always says something funny at rehearsal. Next time it happens, add it here so nobody forgets.') }}
                        @else
                            {{ __('Someone always says something funny at rehearsal. When a quote is added, you\'ll see it here.') }}
                        @endcan
                    </flux:text>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2" data-test="quotes-list">
                    @foreach ($this->quotes as $quote)
                        <figure class="flex flex-col rounded-2xl border border-zinc-200/70 p-6 dark:border-zinc-700" wire:key="quote-{{ $quote->id }}" data-test="quote">
                            <blockquote class="text-lg font-semibold leading-snug text-zinc-900 dark:text-white">
                                &ldquo;{{ $quote->body }}&rdquo;
                            </blockquote>

                            <figcaption class="mt-4 flex-1">
                                <flux:text class="font-bold text-zinc-800! dark:text-zinc-100!" data-test="quote-speaker">{{ $quote->speakerName() }}</flux:text>
                                @if ($quote->event || $quote->day())
                                    <flux:text class="text-sm" data-test="quote-where">
                                        @if ($quote->event)
                                            {{ __('At :event, :date', ['event' => $quote->event->title, 'date' => Display::date($quote->day())]) }}
                                        @else
                                            {{ Display::date($quote->day()) }}
                                        @endif
                                    </flux:text>
                                @endif
                            </figcaption>

                            @can('delete', $quote)
                                <div class="mt-4">
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        icon="trash"
                                        wire:click="delete({{ $quote->id }})"
                                        wire:confirm="{{ __('Remove this quote? Nobody will see it again.') }}"
                                        data-test="remove-quote-button"
                                    >
                                        {{ __('Remove') }}
                                    </flux:button>
                                </div>
                            @endcan
                        </figure>
                    @endforeach
                </div>
            @endif
        </x-pages::ensemble.layout>
    @endif
</section>
