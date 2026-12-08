<x-layouts::app :title="__('Home')">
    <div class="space-y-10">
        <div>
            <flux:heading size="xl" level="1" class="text-3xl! sm:text-4xl!">
                {{ __('Hi :name, welcome in.', ['name' => Str::before(auth()->user()->name, ' ')]) }}
            </flux:heading>
            <flux:text class="mt-2 text-lg">{{ __('This is your home in ensemblx.') }}</flux:text>
        </div>

        <div class="rounded-3xl border border-zinc-200/70 bg-white px-8 py-16 text-center shadow-sm dark:border-zinc-800 dark:bg-zinc-800">
            <flux:heading size="lg" level="2">{{ __('It\'s nice and quiet in here.') }}</flux:heading>
            <flux:text class="mx-auto mt-2 max-w-md text-base">
                {{ __('Nothing to see yet. As your ensemble gets going, everything you need will show up right here.') }}
            </flux:text>
        </div>
    </div>
</x-layouts::app>
