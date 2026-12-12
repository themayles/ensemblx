<?php

use App\Actions\Events\AnswerEvent;
use App\Enums\EventAnswer;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\EventReply;
use App\Models\Membership;
use App\Support\Birthdays;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * The person's memberships in ensembles they can open, by ensemble id.
     *
     * @return Collection<int, Membership>
     */
    #[Computed]
    public function memberships(): Collection
    {
        return Auth::user()->openEnsembles()->mapWithKeys(function (Ensemble $ensemble) {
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
     * Whether any birthdays are coming up. They have their own card, but count for the quiet message.
     */
    #[Computed]
    public function hasBirthdays(): bool
    {
        return Birthdays::upcoming(Auth::user())->isNotEmpty();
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

            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                @foreach ($this->events as $event)
                    @include('pages.events.card', [
                        'event' => $event,
                        'mine' => $this->myAnswers[$event->id] ?? null,
                        'canAnswer' => ! $event->isCancelled(),
                        'showEnsemble' => true,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if ($this->nextPerformances->isNotEmpty())
        <section data-test="home-next-performances">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">{{ __('Next performance') }}</flux:heading>
            <flux:text class="mt-1 text-base">{{ __('Nothing to perform in that time, so here\'s what\'s next.') }}</flux:text>

            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                @foreach ($this->nextPerformances as $event)
                    @include('pages.events.card', [
                        'event' => $event,
                        'mine' => $this->myAnswers[$event->id] ?? null,
                        'canAnswer' => true,
                        'showEnsemble' => true,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if ($this->events->isEmpty() && $this->nextPerformances->isEmpty() && ! $this->hasBirthdays)
        <div class="rounded-2xl border border-zinc-200 px-6 py-16 text-center sm:px-8 dark:border-zinc-700" data-test="home-quiet">
            <flux:heading size="lg" level="2" class="font-bold!">{{ __('It\'s nice and quiet in here.') }}</flux:heading>
            <flux:text class="mx-auto mt-2 max-w-md text-base">
                {{ __('Nothing to see yet. As your :ensemble gets going, everything you need will show up right here.', ['ensemble' => Auth::user()->currentEnsemble()?->word() ?? 'ensemble']) }}
            </flux:text>
        </div>
    @endif
</div>
