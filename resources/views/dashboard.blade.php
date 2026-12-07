<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        {{-- Temporary: shows the active ensemble so switching can be seen. Remove when the dashboard is designed. --}}
        @if ($activeEnsemble = auth()->user()->currentEnsemble())
            <flux:heading size="xl" data-test="dashboard-active-ensemble">{{ $activeEnsemble->name }}</flux:heading>
        @endif

        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
                <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
            </div>
            <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
                <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
            </div>
            <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
                <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
            </div>
        </div>
        <div class="relative h-full flex-1 overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
            <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:text>{{ __('Loving ensemblx? Create a space for your other ensemble(s).') }}</flux:text>

            <flux:button :href="route('ensembles.create')" icon="plus" wire:navigate data-test="create-ensemble-link">
                {{ __('Create ensemble') }}
            </flux:button>
        </div>
    </div>
</x-layouts::app>
