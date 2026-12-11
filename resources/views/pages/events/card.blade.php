{{-- One event in a list. Expects $event. --}}
<a
    href="{{ route('events.show', $event) }}"
    wire:navigate
    wire:key="event-{{ $event->id }}"
    @class([
        'flex items-start gap-5 rounded-2xl border border-zinc-200/70 bg-white p-6 shadow-sm transition hover:border-accent hover:shadow dark:border-zinc-700 dark:bg-zinc-800',
        'opacity-70' => $event->isCancelled(),
    ])
    data-test="event"
>
    <div class="w-16 shrink-0 rounded-xl bg-accent/10 py-2 text-center text-accent-content">
        <div class="text-xs font-semibold uppercase tracking-wide">{{ $event->date->format('D') }}</div>
        <div class="text-2xl font-black leading-tight">{{ $event->date->format('j') }}</div>
        <div class="text-xs font-semibold uppercase tracking-wide">{{ $event->date->format('M') }}</div>
    </div>

    <div class="min-w-0 flex-1">
        <flux:heading size="lg" level="3" @class(['font-bold!', 'line-through' => $event->isCancelled()])>{{ $event->title }}</flux:heading>

        <flux:text class="mt-1">
            {{ \App\Support\Display::date($event->date) }}, {{ \App\Support\Display::time($event->start_time) }}
        </flux:text>
        <flux:text class="truncate">{{ $event->place }}</flux:text>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <flux:badge size="sm" color="zinc">{{ $event->type->label() }}</flux:badge>

            @if ($event->status === \App\Enums\EventStatus::Tbc)
                <flux:badge size="sm" color="amber" data-test="tbc-badge">{{ __('TBC') }}</flux:badge>
            @elseif ($event->isCancelled())
                <flux:badge size="sm" color="red" data-test="cancelled-badge">{{ __('Cancelled') }}</flux:badge>
            @endif
        </div>
    </div>
</a>
