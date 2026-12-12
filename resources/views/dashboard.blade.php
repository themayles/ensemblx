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

        {{-- Two equal columns on desktop: the left holds the friendly bits, the right your events.
             On phones one column, in Richard's order: quote, events, birthdays, then the rest. --}}
        <div class="flex flex-col gap-10 lg:grid lg:grid-cols-2 lg:items-start lg:gap-12 lg:relative" data-test="home-columns">
            {{-- Desktop only: a thin light grey line between the columns, stopping short of both ends.
                 Richard may drop it later: delete this one line. --}}
            <div class="pointer-events-none absolute inset-y-14 left-1/2 hidden w-px bg-zinc-200 lg:block dark:bg-zinc-700" aria-hidden="true" data-test="home-divider"></div>
            {{-- "contents" on phones lets the events slot in between these cards; a real column from lg up. --}}
            <div class="contents lg:flex lg:flex-col lg:gap-10" data-test="home-left">
                {{-- Same style as the events heading, so both columns start level. --}}
                <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl! -mb-6" data-test="home-overview-heading">{{ __('Your ensemblx overview') }}</flux:heading>

                @if ($quote)
                    <figure class="rounded-3xl bg-white px-6 py-8 text-center shadow-sm ring-1 ring-zinc-200/70 sm:px-12 sm:py-10 dark:bg-zinc-800 dark:ring-zinc-700" data-test="home-quote">
                        <blockquote class="mx-auto max-w-2xl text-2xl font-extrabold leading-snug tracking-tight text-zinc-900 sm:text-3xl dark:text-white">
                            &ldquo;{{ $quote->body }}&rdquo;
                        </blockquote>
                        <figcaption class="mt-4">
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                {{-- Their band photo; initials for a member without one, or for someone typed in by name. --}}
                                <x-member-photo :name="$quote->speakerName()" :url="$quote->saidBy?->photoUrl()" size="lg" class="mr-1" />
                                <flux:text class="text-base font-bold text-zinc-800! dark:text-zinc-100!" data-test="home-quote-speaker">{{ $quote->speakerName() }}</flux:text>
                                {{-- Which band, only worth saying when you are in more than one. --}}
                                @if ($quoteShowsBand)
                                    <flux:badge size="sm" color="orange" data-test="home-quote-ensemble">{{ $quote->ensemble->short_name ?: $quote->ensemble->name }}</flux:badge>
                                @endif
                            </div>
                            @if ($quote->event)
                                <flux:text class="text-sm">{{ __('At :event, :date', ['event' => $quote->event->title, 'date' => \App\Support\Display::date($quote->day())]) }}</flux:text>
                            @elseif ($quote->day())
                                <flux:text class="text-sm">{{ \App\Support\Display::date($quote->day()) }}</flux:text>
                            @endif
                        </figcaption>
                    </figure>
                @elseif ($quoteEnsemble = auth()->user()->currentEnsemble())
                    @can('create', [\App\Models\Quote::class, $quoteEnsemble])
                        <div class="rounded-2xl border border-zinc-200 px-6 py-8 text-center sm:px-8 dark:border-zinc-700" data-test="home-quote-empty">
                            <flux:text class="mx-auto max-w-md text-base">
                                {{ __('Heard someone from :band say something amusing and/or clever?', ['band' => $quoteEnsemble->name]) }}
                                <flux:link :href="route('ensemble.quotes')" wire:navigate class="font-semibold" data-test="home-quote-add">{{ __('Add it to the Quotes page') }}</flux:link>
                                {{ __('and you\'ll see it pop up here.') }}
                            </flux:text>
                        </div>
                    @endcan
                @endif

                {{-- These three go under the events on phones. --}}
                <div class="max-lg:order-1">
                    <livewire:pages::home.birthdays />
                </div>

                <div class="max-lg:order-1">
                    <livewire:pages::home.activity />
                </div>

                <div class="max-lg:order-1">
                    <livewire:pages::home.active />
                </div>
            </div>

            <div class="min-w-0" data-test="home-right">
                <livewire:pages::home.upcoming />
            </div>
        </div>

        <flux:text class="text-center text-sm" data-test="start-another-ensemble">
            {{ __('Loving ensemblx?') }}
            <flux:link :href="route('ensembles.create')" wire:navigate>{{ __('Try it with another ensemble you belong to.') }}</flux:link>
        </flux:text>
    </div>
</x-layouts::app>
