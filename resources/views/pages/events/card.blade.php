{{-- One event in a list. Expects $event, and $mine and $canAnswer for this person. $showEnsemble adds the ensemble's short name. --}}
<div
    wire:key="event-{{ $event->id }}"
    @class([
        'relative grid grid-cols-[auto_minmax(0,1fr)] items-start gap-4 rounded-2xl border border-zinc-200/70 bg-white p-4 shadow-sm transition hover:border-accent hover:shadow sm:gap-x-5 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800',
        'opacity-70' => $event->isCancelled(),
    ])
    data-test="event"
>
    @php($isPerformance = $event->type === \App\Enums\EventType::Performance)

    <div @class([
        'w-14 rounded-xl py-2 text-center sm:w-16',
        'bg-accent text-accent-foreground' => $isPerformance,
        'bg-accent/10 text-accent-content' => ! $isPerformance,
    ]) @if ($isPerformance) data-test="performance-date" @endif>
        <div class="text-xs font-semibold uppercase tracking-wide">{{ $event->date->format('D') }}</div>
        <div class="text-2xl font-black leading-tight">{{ $event->date->format('j') }}</div>
        <div class="text-xs font-semibold uppercase tracking-wide">{{ $event->date->format('M') }}</div>
    </div>

    <div class="min-w-0">
        <a href="{{ route('events.show', $event) }}" wire:navigate class="after:absolute after:inset-0 after:rounded-2xl" data-test="event-link">
            <flux:heading size="lg" level="3" @class(['font-bold!', 'line-through' => $event->isCancelled()])>{{ $event->title }}</flux:heading>
        </a>

        <flux:text class="mt-1">
            {{ \App\Support\Display::date($event->date) }}, {{ \App\Support\Display::time($event->start_time) }}
        </flux:text>
        <flux:text class="truncate">{{ $event->place }}</flux:text>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            @if ($showEnsemble ?? false)
                <flux:badge size="sm" color="orange" data-test="event-ensemble">{{ $event->ensemble->short_name ?: $event->ensemble->name }}</flux:badge>
            @endif
            @if ($isPerformance)
                <flux:badge size="sm" color="orange" variant="solid" data-test="performance-tag">{{ $event->type->label() }}</flux:badge>
            @else
                <flux:badge size="sm" color="zinc">{{ $event->type->label() }}</flux:badge>
            @endif

            @if ($event->status === \App\Enums\EventStatus::Tbc)
                <flux:badge size="sm" color="amber" data-test="tbc-badge">{{ __('TBC') }}</flux:badge>
            @elseif ($event->isCancelled())
                <flux:badge size="sm" color="red" data-test="cancelled-badge">{{ __('Cancelled') }}</flux:badge>
            @endif

            @if (! $canAnswer && $mine)
                <flux:badge size="sm" :color="$mine === \App\Enums\EventAnswer::Yes ? 'green' : 'zinc'" data-test="my-answer">
                    {{ $mine === \App\Enums\EventAnswer::Yes ? __('You said yes') : __('You said no') }}
                </flux:badge>
            @endif
        </div>
    </div>

    @if ($canAnswer)
        {{-- Full width under the date on a phone; under the details on bigger screens. --}}
        <div class="relative z-10 col-span-2 sm:col-span-1 sm:col-start-2 sm:-mt-1" data-test="card-answer">
            @include('pages.events.answer-buttons', ['mine' => $mine, 'action' => 'answer('.$event->id.', '])
        </div>
    @endif
</div>
