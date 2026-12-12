<x-layouts::app :title="__('Home')">
    <div class="space-y-10">
        @if (session('ensemble-created'))
            <div class="rounded-2xl bg-green-50 px-5 py-4 text-green-900 dark:bg-green-900/30 dark:text-green-100" data-test="ensemble-created">
                {{ __(':name is ready, and you\'re looking after it.', ['name' => session('ensemble-created')]) }}
            </div>
        @endif

        @if ($showGreeting)
            <div data-test="greeting">
                <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">
                    {{ __('Hi :name, welcome in.', ['name' => auth()->user()->first_name]) }}
                </flux:heading>
                <flux:text class="mt-2 text-lg">{{ __('This is your home in ensemblx.') }}</flux:text>
            </div>
        @endif

        {{-- Invitations waiting for this person, so they're not only in an email. --}}
        <livewire:pages::home.invitations />

        {{-- The same overview each band has on its own page, here for all your bands. --}}
        <x-overview :quote="$quote" :quote-shows-band="$quoteShowsBand" />

        <flux:text class="text-center text-sm" data-test="start-another-ensemble">
            {{ __('Loving ensemblx?') }}
            <flux:link :href="route('ensembles.create')" wire:navigate>{{ __('Try it with another ensemble you belong to.') }}</flux:link>
        </flux:text>
    </div>
</x-layouts::app>
