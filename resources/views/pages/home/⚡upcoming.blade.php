<?php

use App\Actions\Events\AnswerEvent;
use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    /**
     * Set on a band's own overview page: only that band. Left empty on Home: all your bands.
     */
    #[Locked]
    public ?Ensemble $ensemble = null;

    /**
     * The person's memberships in ensembles they can open, by ensemble id.
     *
     * @return Collection<int, Membership>
     */
    #[Computed]
    public function memberships(): Collection
    {
        return Auth::user()->openEnsembles($this->ensemble)->mapWithKeys(function (Ensemble $ensemble) {
            /** @var Membership $membership */
            $membership = $ensemble->getRelation('membership');
            $membership->setRelation('ensemble', $ensemble);

            return [$ensemble->id => $membership];
        });
    }

    /**
     * Events for this person in all their ensembles, from today until the
     * number of days they picked, soonest first.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        $days = Auth::user()->upcoming_days;

        return $this->memberships
            ->flatMap(function (Membership $membership) use ($days) {
                $today = now($membership->ensemble->timezone);

                return Event::forMembership($membership)
                    ->whereDate('date', '>=', $today->toDateString())
                    ->whereDate('date', '<=', $today->addDays($days)->toDateString())
                    ->get()
                    ->each(fn (Event $event) => $event->setRelation('ensemble', $membership->ensemble));
            })
            ->sortBy(fn (Event $event) => $event->date->toDateString().' '.substr($event->start_time, 0, 5))
            ->values();
    }

    /**
     * For each ensemble with no performance in that time, its next one.
     *
     * @return Collection<int, Event>
     */
    #[Computed]
    public function nextPerformances(): Collection
    {
        $covered = $this->events
            ->filter(fn (Event $event) => $event->type === EventType::Performance && ! $event->isCancelled())
            ->pluck('ensemble_id')
            ->all();

        return $this->memberships
            ->reject(fn (Membership $membership) => in_array($membership->ensemble_id, $covered, true))
            ->map(function (Membership $membership) {
                $event = Event::forMembership($membership)
                    ->where('type', EventType::Performance->value)
                    ->where('status', '!=', EventStatus::Cancelled->value)
                    ->whereDate('date', '>', now($membership->ensemble->timezone)->addDays(Auth::user()->upcoming_days)->toDateString())
                    ->orderBy('date')
                    ->orderBy('start_time')
                    ->first();

                $event?->setRelation('ensemble', $membership->ensemble);

                return $event;
            })
            ->filter()
            ->sortBy(fn (Event $event) => $event->date->toDateString().' '.substr($event->start_time, 0, 5))
            ->values();
    }

    /**
     * This person's answers to the listed events, by event id.
     *
     * @return array<int, EventAnswer>
     */
    #[Computed]
    public function myAnswers(): array
    {
        $events = $this->events->merge($this->nextPerformances);

        if ($events->isEmpty()) {
            return [];
        }

        return EventReply::query()
            ->whereIn('membership_id', $this->memberships->pluck('id'))
            ->whereIn('event_id', $events->pluck('id'))
            ->get()
            ->mapWithKeys(fn (EventReply $reply) => [$reply->event_id => $reply->answer])
            ->all();
    }

    /**
     * Say yes or no to an event straight from the home page.
     */
    public function answer(int $eventId, string $answer): void
    {
        $choice = EventAnswer::tryFrom($answer);
        $event = Event::find($eventId);
        $membership = $event === null ? null : $this->memberships->get($event->ensemble_id);

        abort_if($choice === null || $event === null || $membership === null, 404);

        app(AnswerEvent::class)->handle($event, $membership, $choice, Auth::user());

        unset($this->myAnswers);
    }
}; ?>

<div class="space-y-10">
    @if ($this->events->isNotEmpty())
        <section data-test="home-upcoming">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">
                {{ trans_choice('{1} Coming up today and tomorrow|[2,*] Coming up in the next :count days', Auth::user()->upcoming_days, ['count' => Auth::user()->upcoming_days]) }}
            </flux:heading>

            <div class="mt-4 grid gap-4">
                @foreach ($this->events as $event)
                    @include('pages.events.card', [
                        'event' => $event,
                        'mine' => $this->myAnswers[$event->id] ?? null,
                        'canAnswer' => ! $event->isCancelled(),
                        'showEnsemble' => $this->ensemble === null,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if ($this->nextPerformances->isNotEmpty())
        <section data-test="home-next-performances">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">{{ __('Next performance') }}</flux:heading>
            <flux:text class="mt-1 text-base">{{ __('Nothing to perform in that time, so here\'s what\'s next.') }}</flux:text>

            <div class="mt-4 grid gap-4">
                @foreach ($this->nextPerformances as $event)
                    @include('pages.events.card', [
                        'event' => $event,
                        'mine' => $this->myAnswers[$event->id] ?? null,
                        'canAnswer' => true,
                        'showEnsemble' => $this->ensemble === null,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if ($this->events->isEmpty() && $this->nextPerformances->isEmpty())
        @php($emptyEnsemble = $this->ensemble ?? Auth::user()->currentEnsemble())
        <div class="rounded-2xl border border-zinc-200 px-6 py-12 text-center sm:px-8 dark:border-zinc-700" data-test="home-events-empty">
            <flux:heading size="lg" level="2" class="font-bold!">{{ __('Events will show here') }}</flux:heading>

            @if ($emptyEnsemble && Auth::user()->can('create', [\App\Models\Event::class, $emptyEnsemble]))
                <flux:button :href="route('events.create')" wire:navigate variant="primary" icon="plus" class="mt-6" data-test="home-add-event">
                    {{ __('Add an event') }}
                </flux:button>
            @endif
        </div>
    @endif
</div>
