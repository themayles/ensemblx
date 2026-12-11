<?php

use App\Actions\Events\AnswerEvent;
use App\Enums\EventAnswer;
use App\Models\Event;
use App\Models\Membership;
use App\Support\Display;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Will you be there?')] class extends Component {
    #[Locked]
    public int $eventId;

    #[Locked]
    public int $membershipId;

    /** The answer from the email button, waiting to be confirmed. */
    public string $answer = 'yes';

    public bool $saved = false;

    /**
     * The link is signed, so it can only be for this person and this event.
     * Opening it records nothing: email checkers open links too.
     */
    public function mount(Event $event, Membership $membership, string $answer): void
    {
        abort_unless((int) $membership->ensemble_id === (int) $event->ensemble_id && $event->isFor($membership), 404);

        $this->eventId = $event->id;
        $this->membershipId = $membership->id;
        $this->answer = $answer;
    }

    #[Computed]
    public function event(): Event
    {
        return Event::with('ensemble')->findOrFail($this->eventId);
    }

    #[Computed]
    public function membership(): Membership
    {
        return Membership::with('user')->findOrFail($this->membershipId);
    }

    #[Computed]
    public function open(): bool
    {
        return $this->event->canBeAnsweredBy($this->membership);
    }

    #[Computed]
    public function current(): ?EventAnswer
    {
        return $this->event->answerOf($this->membership);
    }

    public function switchTo(string $answer): void
    {
        $this->answer = EventAnswer::tryFrom($answer)?->value ?? 'yes';
    }

    public function confirm(): void
    {
        $choice = EventAnswer::tryFrom($this->answer) ?? EventAnswer::Yes;

        app(AnswerEvent::class)->handle($this->event, $this->membership, $choice, $this->membership->user);

        $this->saved = true;
        unset($this->current);
    }
}; ?>

<div class="flex flex-col gap-6 text-center">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Hi :name,', ['name' => $this->membership->user->first_name]) }}</flux:heading>
        <flux:text class="mt-1 text-base">{{ $this->event->ensemble->name }}</flux:text>
    </div>

    <div class="rounded-2xl bg-zinc-50 p-5 text-left dark:bg-zinc-900/40" data-test="answer-event">
        <flux:heading size="lg" level="2" @class(['font-bold!', 'line-through' => $this->event->isCancelled()])>{{ $this->event->title }}</flux:heading>
        <flux:text class="mt-1">{{ Display::date($this->event->date) }}, {{ Display::time($this->event->start_time) }}</flux:text>
        <flux:text>{{ $this->event->place }}</flux:text>
    </div>

    @if ($saved)
        <div data-test="answer-saved">
            <flux:heading size="lg" level="2" class="font-bold!">
                {{ $this->current === \App\Enums\EventAnswer::Yes ? __('Thanks! You\'re down as coming.') : __('Thanks for letting us know. You\'re down as not coming.') }}
            </flux:heading>
            <flux:text class="mt-2">{{ __('Plans changed? Use the other button in the email any time before the day.') }}</flux:text>
        </div>
    @elseif (! $this->open)
        <div data-test="answer-closed">
            <flux:heading size="lg" level="2" class="font-bold!">
                {{ $this->event->isCancelled() ? __('This event has been cancelled. No need to come.') : __('This event has been and gone.') }}
            </flux:heading>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @if ($answer === 'yes')
                <flux:button variant="primary" color="green" icon="check" wire:click="confirm" class="w-full" data-test="confirm-answer">
                    {{ __('Yes, I\'ll be there') }}
                </flux:button>
                <flux:button variant="ghost" size="sm" wire:click="switchTo('no')" data-test="switch-answer">
                    {{ __('Oops, I meant I can\'t make it') }}
                </flux:button>
            @else
                <flux:button variant="primary" color="red" icon="x-mark" wire:click="confirm" class="w-full" data-test="confirm-answer">
                    {{ __('Confirm I can\'t make it') }}
                </flux:button>
                <flux:button variant="ghost" size="sm" wire:click="switchTo('yes')" data-test="switch-answer">
                    {{ __('Oops, I meant I\'ll be there') }}
                </flux:button>
            @endif

            @if ($this->current)
                <flux:text class="text-sm" data-test="answer-current">
                    {{ $this->current === \App\Enums\EventAnswer::Yes ? __('Right now you\'re down as coming.') : __('Right now you\'re down as not coming.') }}
                </flux:text>
            @endif
        </div>
    @endif
</div>
