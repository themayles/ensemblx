<div>
    <div class="mb-8 w-full">
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!" data-test="ensemble-heading">{{ $ensemble->name }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('Everything about your :ensemble, in one place.', ['ensemble' => $ensemble->word()]) }}</flux:text>
    </div>

    <flux:navbar aria-label="{{ __('Ensemble') }}" class="-mx-3 mb-8 overflow-x-auto">
        <flux:navbar.item :href="route('ensemble.overview')" :current="($tab ?? '') === 'overview'" wire:navigate data-test="overview-tab">{{ __('Overview') }}</flux:navbar.item>
        <flux:navbar.item :href="route('ensemble.members')" :current="($tab ?? '') === 'members'" wire:navigate>{{ __('Members') }}</flux:navbar.item>
        <flux:navbar.item :href="route('events')" :current="($tab ?? '') === 'events'" wire:navigate data-test="events-tab">{{ __('Events') }}</flux:navbar.item>
        <flux:navbar.item :href="route('ensemble.groups')" :current="($tab ?? '') === 'groups'" wire:navigate>{{ __('Groups') }}</flux:navbar.item>
        <flux:navbar.item :href="route('ensemble.quotes')" :current="($tab ?? '') === 'quotes'" wire:navigate data-test="quotes-tab">{{ __('Quotes') }}</flux:navbar.item>
        @can('viewSettings', $ensemble)
            <flux:navbar.item :href="route('ensemble.settings')" :current="($tab ?? '') === 'settings'" wire:navigate data-test="settings-tab">{{ __('Settings') }}</flux:navbar.item>
        @endcan
    </flux:navbar>

    {{-- "bare" pages, like the Overview, bring their own cards, so they skip the box around the tab. --}}
    @if ($bare ?? false)
        {{ $slot }}
    @else
        <div class="sm:rounded-2xl sm:border sm:border-zinc-200 sm:p-8 dark:sm:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!" data-test="section-heading">{{ $heading ?? '' }}</flux:heading>
                {{ $action ?? '' }}
            </div>
            @isset($subheading)
                <flux:text class="mt-1 text-base">{{ $subheading }}</flux:text>
            @endisset

            <div class="mt-6 w-full">
                {{ $slot }}
            </div>
        </div>
    @endif
</div>
