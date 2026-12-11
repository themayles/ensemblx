{{-- The Events tab of the Ensemble section, with Coming up and Past events. Expects $ensemble and $tab. --}}
<x-pages::ensemble.layout :ensemble="$ensemble" tab="events" :heading="__('Events')">
    <x-slot:action>
        @can('create', [\App\Models\Event::class, $ensemble])
            <flux:button :href="route('events.create')" variant="primary" icon="plus" wire:navigate data-test="new-event-button">
                {{ __('Add an event') }}
            </flux:button>
        @endcan
    </x-slot:action>

    <flux:navbar aria-label="{{ __('Events') }}" class="-mx-3 -mt-2 mb-6 overflow-x-auto">
        <flux:navbar.item :href="route('events')" :current="($tab ?? '') === 'upcoming'" wire:navigate data-test="upcoming-tab">{{ __('Coming up') }}</flux:navbar.item>
        <flux:navbar.item :href="route('events.past')" :current="($tab ?? '') === 'past'" wire:navigate data-test="past-tab">{{ __('Past events') }}</flux:navbar.item>
    </flux:navbar>

    {{ $slot }}
</x-pages::ensemble.layout>
