<div>
    <div class="mb-8 w-full">
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!" data-test="admin-heading">{{ __(':Ensemble Admin', ['ensemble' => $ensemble->word()]) }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('The behind the scenes view of :name.', ['name' => $ensemble->name]) }}</flux:text>
    </div>

    <flux:navbar aria-label="{{ __(':Ensemble Admin', ['ensemble' => $ensemble->word()]) }}" class="-mx-3 mb-8 overflow-x-auto">
        <flux:navbar.item :href="route('admin')" :current="($tab ?? '') === 'overview'" wire:navigate data-test="admin-overview-tab">{{ __('Overview') }}</flux:navbar.item>
        <flux:navbar.item :href="route('admin.members')" :current="($tab ?? '') === 'members'" wire:navigate data-test="admin-members-tab">{{ __('Members') }}</flux:navbar.item>
        <flux:navbar.item :href="route('admin.events')" :current="($tab ?? '') === 'events'" wire:navigate data-test="admin-events-tab">{{ __('Events') }}</flux:navbar.item>
        <flux:navbar.item :href="route('admin.notes')" :current="($tab ?? '') === 'notes'" wire:navigate data-test="admin-notes-tab">{{ __('Notes') }}</flux:navbar.item>
    </flux:navbar>

    <div class="sm:rounded-2xl sm:border sm:border-zinc-200 sm:p-8 dark:sm:border-zinc-700">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!" data-test="section-heading">{{ $heading ?? '' }}</flux:heading>
            {{ $action ?? '' }}
        </div>
        @php
            $subtabs = match ($tab ?? '') {
                'members' => [
                    ['label' => __('Everyone'), 'route' => 'admin.members'],
                    ['label' => __('Invitations'), 'route' => 'admin.invitations'],
                    ['label' => __('Instruments'), 'route' => 'admin.instruments'],
                    ['label' => __('Birthdays'), 'route' => 'admin.birthdays'],
                ],
                'events' => [
                    ['label' => __('Coming up'), 'route' => 'admin.events'],
                    ['label' => __('Past'), 'route' => 'admin.events.past'],
                ],
                default => [],
            };
        @endphp
        @if ($subtabs !== [])
            <div class="mt-4 flex flex-wrap gap-2" data-test="admin-subtabs">
                @foreach ($subtabs as $item)
                    @php($isCurrent = ($subtab ?? null) === $item['route'])
                    <a
                        href="{{ route($item['route']) }}"
                        wire:navigate
                        @if ($isCurrent) aria-current="page" @endif
                        @class([
                            'rounded-full px-3 py-1 text-sm font-medium transition',
                            'bg-accent/10 text-accent-content' => $isCurrent,
                            'text-zinc-600 hover:bg-zinc-900/5 hover:text-zinc-900 dark:text-white/70 dark:hover:bg-white/10 dark:hover:text-white' => ! $isCurrent,
                        ])
                        data-test="subtab-{{ $item['route'] }}"
                    >{{ $item['label'] }}</a>
                @endforeach
            </div>
        @endif

        @isset($subheading)
            <flux:text class="mt-4 text-base">{{ $subheading }}</flux:text>
        @endisset

        <div class="mt-6 w-full">
            {{ $slot }}
        </div>
    </div>
</div>
