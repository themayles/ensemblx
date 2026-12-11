<div>
    <div class="mb-8 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1" class="text-xl! font-black! tracking-tight! sm:text-2xl!" data-test="events-heading">{{ __('Events') }}</flux:heading>
            <flux:text class="mt-2 text-lg">{{ __('What your :ensemble has on, and where to be.', ['ensemble' => $ensemble->word()]) }}</flux:text>
        </div>

        @can('create', [\App\Models\Event::class, $ensemble])
            <flux:button :href="route('events.create')" variant="primary" icon="plus" wire:navigate data-test="new-event-button">
                {{ __('Add an event') }}
            </flux:button>
        @endcan
    </div>

    <flux:navbar aria-label="{{ __('Events') }}" class="-mx-3 mb-8 overflow-x-auto">
        <flux:navbar.item :href="route('events')" :current="($tab ?? '') === 'upcoming'" wire:navigate data-test="upcoming-tab">{{ __('Coming up') }}</flux:navbar.item>
        <flux:navbar.item :href="route('events.past')" :current="($tab ?? '') === 'past'" wire:navigate data-test="past-tab">{{ __('Past events') }}</flux:navbar.item>
    </flux:navbar>

    {{ $slot }}
</div>
