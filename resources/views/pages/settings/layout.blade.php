<div>
    <flux:navbar aria-label="{{ __('Settings') }}" class="-mx-3 mb-8 overflow-x-auto">
        <flux:navbar.item :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate>{{ __('Name and email') }}</flux:navbar.item>
        @unless (\App\Support\Impersonation::active())
            <flux:navbar.item :href="route('security.edit')" :current="request()->routeIs('security.edit')" wire:navigate data-test="security-tab">{{ __('Password and log in') }}</flux:navbar.item>
        @endunless
        <flux:navbar.item :href="route('home-settings.edit')" :current="request()->routeIs('home-settings.edit')" wire:navigate data-test="home-settings-tab">{{ __('Home page') }}</flux:navbar.item>
        <flux:navbar.item :href="route('appearance.edit')" :current="request()->routeIs('appearance.edit')" wire:navigate>{{ __('Light or dark') }}</flux:navbar.item>
    </flux:navbar>

    <div class="sm:rounded-2xl sm:border sm:border-zinc-200 sm:p-8 dark:sm:border-zinc-700">
        <flux:heading size="lg" level="2" class="font-extrabold! tracking-tight!">{{ $heading ?? '' }}</flux:heading>
        <flux:text class="mt-1 text-base">{{ $subheading ?? '' }}</flux:text>

        <div class="mt-6 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
