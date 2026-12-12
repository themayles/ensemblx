<?php

use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Quote;
use App\Support\Display;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Add a quote')] class extends Component {
    public Ensemble $ensemble;

    public string $body = '';
    public string $said_by = '';
    public string $said_by_name = '';
    public string $event_id = '';
    public string $said_on = '';

    /**
     * Everyone in the ensemble being looked at, except guests, can add a quote.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        abort_if($ensemble === null, 404);

        Gate::authorize('create', [Quote::class, $ensemble]);

        $this->ensemble = $ensemble;
    }

    /**
     * Everyone in the ensemble, A to Z, to pick who said it.
     *
     * @return Collection<int, Membership>
     */
    #[Computed]
    public function people(): Collection
    {
        return Membership::query()
            ->where('ensemble_id', $this->ensemble->id)
            ->with('user')
            ->get()
            ->sortBy(fn (Membership $membership) => mb_strtolower($membership->user->name))
            ->values();
    }

    /**
     * Events this person can see, from today back, most recent first.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        $membership = Auth::user()->membershipOf($this->ensemble);

        if ($membership === null) {
            return new Collection;
        }

        return Event::visibleTo($membership)
            ->whereDate('date', '<=', now($this->ensemble->timezone)->toDateString())
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->limit(100)
            ->get();
    }

    public function create(): void
    {
        Gate::authorize('create', [Quote::class, $this->ensemble]);

        $validated = $this->validate(
            Quote::rules($this->ensemble, $this->events->modelKeys()),
            attributes: Quote::attributes(),
        );

        $membership = $validated['said_by'] === 'other'
            ? null
            : $this->people->firstWhere('id', (int) $validated['said_by']);

        DB::transaction(function () use ($validated, $membership) {
            $quote = new Quote([
                'body' => trim($validated['body']),
                'said_by_membership_id' => $membership?->id,
                'said_by_name' => $membership !== null ? $membership->user->name : trim((string) $validated['said_by_name']),
                'event_id' => filled($validated['event_id']) ? (int) $validated['event_id'] : null,
                'said_on' => filled($validated['event_id']) || blank($validated['said_on']) ? null : $validated['said_on'],
            ]);
            $quote->ensemble()->associate($this->ensemble);
            $quote->created_by = Auth::id();
            $quote->save();

            activity('quotes')
                ->performedOn($quote)
                ->causedBy(Auth::user())
                ->event('created')
                ->withProperties($quote->only(['ensemble_id', 'body', 'said_by_membership_id', 'said_by_name', 'event_id', 'said_on']))
                ->log('Added a quote');
        });

        $this->redirectRoute('ensemble.quotes', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Add a quote') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('Who said what? Get it down before everyone forgets.') }}</flux:text>
    </div>

    <div class="sm:rounded-2xl sm:border sm:border-zinc-200 sm:p-8 dark:sm:border-zinc-700">
        <form wire:submit="create" class="flex flex-col gap-6">
            <flux:textarea
                wire:model="body"
                :label="__('What did they say?')"
                rows="3"
                required
                autofocus
                data-test="quote-body"
            />

            <flux:select wire:model.live="said_by" :label="__('Who said it?')" :placeholder="__('Pick someone')" data-test="quote-said-by">
                @foreach ($this->people as $person)
                    <flux:select.option :value="(string) $person->id">{{ $person->user->name }}</flux:select.option>
                @endforeach
                <flux:select.option value="other">{{ __('Someone else') }}</flux:select.option>
            </flux:select>

            @if ($said_by === 'other')
                <flux:input
                    wire:model="said_by_name"
                    :label="__('Their name')"
                    :description="__('For someone not in ensemblx, like a guest conductor.')"
                    type="text"
                    data-test="quote-said-by-name"
                />
            @endif

            <flux:select wire:model.live="event_id" :label="__('Which event?')" :badge="__('Optional')" data-test="quote-event">
                <flux:select.option value="">{{ __('No event') }}</flux:select.option>
                @foreach ($this->events as $event)
                    <flux:select.option :value="(string) $event->id">{{ $event->title }}, {{ Display::date($event->date) }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($event_id === '')
                <flux:input wire:model="said_on" :label="__('When?')" :badge="__('Optional')" type="date" data-test="quote-said-on" />
            @endif

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="save-quote-button">
                    {{ __('Add the quote') }}
                </flux:button>

                <flux:button :href="route('ensemble.quotes')" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Not now') }}
                </flux:button>
            </div>
        </form>
    </div>
</div>
