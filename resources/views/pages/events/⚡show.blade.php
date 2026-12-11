<?php

use App\Actions\Events\AnswerEvent;
use App\Actions\Events\EmailEvent;
use App\Enums\EventAnswer;
use App\Models\Event;
use App\Models\Membership;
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
     * Events open only for people they are for, plus admins and moderators.
     * Opening one from another of your ensembles (say, from the home page)
     * switches to that ensemble. Anyone else gets "not found".
     */
    public function mount(Event $event): void
    {
        $user = Auth::user();

        abort_unless($user->openEnsembles()->contains('id', $event->ensemble_id), 404);
        abort_unless(Gate::allows('view', $event), 404);

        if ($event->ensemble_id !== $user->currentEnsemble()?->id) {
            $user->switchEnsemble($event->ensemble);
        }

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
    #[Computed]
    public function membership(): ?Membership
    {
        return Auth::user()->membershipOf($this->event->ensemble);
    }

    #[Computed]
    public function mine(): ?EventAnswer
    {
        return $this->membership === null ? null : $this->event->answerOf($this->membership);
    }

    #[Computed]
    public function canAnswer(): bool
    {
        return $this->membership !== null && $this->event->canBeAnsweredBy($this->membership);
    }

    /**
     * Everyone the event is for, sorted into yes, no and not answered yet, A to Z.
     *
     * @return array{yes: list<string>, no: list<string>, waiting: list<string>}
     */
    #[Computed]
    public function answers(): array
    {
        $replies = $this->event->replies()->pluck('answer', 'membership_id');

        $sorted = ['yes' => [], 'no' => [], 'waiting' => []];

        $people = $this->event->invitedMemberships()
            ->with('user')
            ->get()
            ->sortBy(fn (Membership $membership) => mb_strtolower($membership->user->name));

        foreach ($people as $membership) {
            $answer = $replies[$membership->id] ?? null;
            $key = match ($answer instanceof EventAnswer ? $answer->value : $answer) {
                'yes' => 'yes',
                'no' => 'no',
                default => 'waiting',
            };
            $sorted[$key][] = $membership->user->name;
        }

        return $sorted;
    }

    public function answer(string $answer): void
    {
        $choice = EventAnswer::tryFrom($answer);

        abort_if($choice === null || $this->membership === null, 404);

        app(AnswerEvent::class)->handle($this->event, $this->membership, $choice, Auth::user());

        unset($this->mine, $this->answers);
    }
    /** How many people the last "Email" press reached, to say so on screen. */
    public ?int $emailed = null;

    /**
     * How many people the email would go to now: everyone it's for who hasn't answered.
     */
    #[Computed]
    public function waitingCount(): int
    {
        return app(EmailEvent::class)->recipients($this->event)->count();
    }

    public function email(): void
    {
        Gate::authorize('update', $this->event);

        $this->emailed = app(EmailEvent::class)->handle($this->event, Auth::user());

        unset($this->waitingCount);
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

        @if ($this->canAnswer)
            <div class="mt-6 rounded-2xl bg-accent/5 p-5" data-test="answer-box">
                <flux:heading size="lg" level="2" class="font-bold!">{{ __('Will you be there?') }}</flux:heading>
                <flux:text class="mt-1">
                    @if ($this->mine === \App\Enums\EventAnswer::Yes)
                        {{ __('You said you\'ll be there. Plans changed? Tap the other button.') }}
                    @elseif ($this->mine === \App\Enums\EventAnswer::No)
                        {{ __('You said you can\'t make it. Plans changed? Tap the other button.') }}
                    @else
                        {{ __('Let everyone know as soon as you can.') }}
                    @endif
                </flux:text>
                <div class="mt-4">
                    @include('pages.events.answer-buttons', ['mine' => $this->mine, 'action' => 'answer('])
                </div>
                <flux:error name="answer" />
            </div>
        @elseif ($this->mine)
            <flux:text class="mt-4 text-base" data-test="my-answer">
                {{ $this->mine === \App\Enums\EventAnswer::Yes ? __('You said you\'d be there.') : __('You said you couldn\'t make it.') }}
            </flux:text>
        @endif

        <dl class="mt-8 space-y-5">
            <div>
                <dt class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ __('When') }}</dt>
                <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100" data-test="event-when">
                    {{ \App\Support\Display::date($event->date) }}
                </dd>
                <dd class="mt-1 text-base text-zinc-800 dark:text-zinc-100" data-test="event-times">
                    @if ($event->arrive_time)
                        {{ __('Arrive :time', ['time' => \App\Support\Display::time($event->arrive_time)]) }} ·
                    @endif
                    {{ __('Start :time', ['time' => \App\Support\Display::time($event->start_time)]) }}
                    @if ($event->finish_time)
                        · {{ __('Finish :time', ['time' => \App\Support\Display::time($event->finish_time)]) }}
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

    @can('update', $event)
        @if (! $event->isCancelled() && ! $event->isPast())
            <div class="rounded-3xl border border-zinc-200/70 bg-white p-6 text-center shadow-sm dark:border-zinc-800 dark:bg-zinc-800" data-test="email-box">
                @if ($emailed !== null)
                    <flux:text class="text-base font-medium" data-test="emailed-note">
                        {{ trans_choice('{0} Everyone has answered, so nobody needed an email.|{1} Emailed 1 person. They can answer straight from the email.|[2,*] Emailed :count people. They can answer straight from the email.', $emailed) }}
                    </flux:text>
                @elseif ($this->waitingCount === 0)
                    <flux:text class="text-base" data-test="everyone-answered">{{ __('Everyone has answered.') }}</flux:text>
                @else
                    <flux:button
                        icon="envelope"
                        wire:click="email"
                        wire:confirm="{{ trans_choice('{1} Email this event to the 1 person who hasn\'t answered?|[2,*] Email this event to the :count people who haven\'t answered?', $this->waitingCount) }}"
                        data-test="email-button"
                    >
                        {{ trans_choice('{1} Email the 1 person who hasn\'t answered|[2,*] Email the :count people who haven\'t answered', $this->waitingCount) }}
                    </flux:button>
                    <flux:text class="mt-2 text-sm">{{ __('They can say yes or no straight from the email, without logging in.') }}</flux:text>
                @endif
            </div>
        @endif
    @endcan

    @can('viewAnswers', $event)
        <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800" data-test="who-is-coming">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight!">{{ __('Who\'s coming') }}</flux:heading>

            <div class="mt-6 grid gap-6 sm:grid-cols-3">
                @foreach ([
                    'yes' => [__('Coming'), 'green'],
                    'no' => [__('Can\'t make it'), 'red'],
                    'waiting' => [__('Not answered yet'), 'zinc'],
                ] as $key => [$label, $color])
                    <div data-test="answers-{{ $key }}">
                        <div class="flex items-center gap-2">
                            <flux:heading size="lg" level="3" class="font-bold!">{{ $label }}</flux:heading>
                            <flux:badge size="sm" :color="$color">{{ count($this->answers[$key]) }}</flux:badge>
                        </div>
                        <ul class="mt-3 space-y-1">
                            @forelse ($this->answers[$key] as $name)
                                <li class="text-sm text-zinc-700 dark:text-zinc-200">{{ $name }}</li>
                            @empty
                                <li class="text-sm text-zinc-400 dark:text-zinc-500">{{ __('Nobody') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    @endcan
</div>
