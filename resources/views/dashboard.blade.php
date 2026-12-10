<x-layouts::app :title="__('Home')">
    <div class="space-y-10">
        @if (session('ensemble-created'))
            <div class="rounded-2xl bg-green-50 px-5 py-4 text-green-900 dark:bg-green-900/30 dark:text-green-100" data-test="ensemble-created">
                {{ __(':name is ready, and you\'re looking after it.', ['name' => session('ensemble-created')]) }}
            </div>
        @endif

        @if ($showGreeting)
            <div data-test="greeting">
                <flux:heading size="xl" level="1" class="text-3xl! sm:text-4xl!">
                    {{ __('Hi :name, welcome in.', ['name' => auth()->user()->first_name]) }}
                </flux:heading>
                <flux:text class="mt-2 text-lg">{{ __('This is your home in ensemblx.') }}</flux:text>
            </div>
        @endif

        <div class="rounded-3xl border border-zinc-200/70 bg-white px-8 py-16 text-center shadow-sm dark:border-zinc-800 dark:bg-zinc-800">
            <flux:heading size="lg" level="2">{{ __('It\'s nice and quiet in here.') }}</flux:heading>
            <flux:text class="mx-auto mt-2 max-w-md text-base">
                {{ __('Nothing to see yet. As your ensemble gets going, everything you need will show up right here.') }}
            </flux:text>
        </div>

        <div class="rounded-3xl border border-dashed border-zinc-300 px-8 py-10 text-center dark:border-zinc-700" data-test="start-another-ensemble">
            <flux:heading size="lg" level="2">{{ __('Loving ensemblx?') }}</flux:heading>
            <flux:text class="mx-auto mt-2 max-w-md text-base">
                {{ __('Try it with another ensemble you belong to.') }}
            </flux:text>
            <flux:button :href="route('ensembles.create')" class="mt-6" wire:navigate>
                {{ __('Start another ensemble') }}
            </flux:button>
        </div>
    </div>
</x-layouts::app>
