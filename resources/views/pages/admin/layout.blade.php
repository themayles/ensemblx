<div>
    <div class="mb-8 w-full">
        <flux:heading size="xl" level="1" class="text-xl! font-black! tracking-tight! sm:text-2xl!" data-test="admin-heading">{{ __(':Ensemble admin', ['ensemble' => $ensemble->word()]) }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('The behind the scenes view of :name.', ['name' => $ensemble->name]) }}</flux:text>
    </div>

    <flux:navbar aria-label="{{ __(':Ensemble admin', ['ensemble' => $ensemble->word()]) }}" class="-mx-3 mb-8 overflow-x-auto">
        <flux:navbar.item :href="route('admin.members')" :current="($tab ?? '') === 'members'" wire:navigate data-test="admin-members-tab">{{ __('Members') }}</flux:navbar.item>
    </flux:navbar>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight!" data-test="section-heading">{{ $heading ?? '' }}</flux:heading>
            {{ $action ?? '' }}
        </div>
        @isset($subheading)
            <flux:text class="mt-1 text-base">{{ $subheading }}</flux:text>
        @endisset

        <div class="mt-6 w-full">
            {{ $slot }}
        </div>
    </div>
</div>
