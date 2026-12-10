<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="border-b border-zinc-200/70 bg-canvas/90 dark:border-zinc-800 dark:bg-zinc-900/90">
            <div class="mx-auto flex max-w-4xl items-center justify-between px-6 py-4">
                <x-app-logo :href="route('dashboard')" wire:navigate data-test="home-link" />

                <div class="flex items-center gap-4">
                    @if ($currentEnsemble = auth()->user()->currentEnsemble())
                        <span class="truncate text-sm font-medium text-zinc-500 dark:text-white/80" data-test="current-ensemble">
                            {{ $currentEnsemble->name }}
                        </span>
                    @endif

                    <flux:dropdown position="bottom" align="end">
                        <flux:profile
                            :name="auth()->user()->name"
                            :initials="auth()->user()->initials()"
                            icon:trailing="chevron-down"
                            data-test="account-menu-button"
                        />

                        <flux:menu>
                            <div class="px-2 py-1.5">
                                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                            </div>

                            <flux:menu.separator />

                            <flux:menu.item :href="route('profile.edit')" icon="cog-6-tooth" wire:navigate>
                                {{ __('Settings') }}
                            </flux:menu.item>

                            <form method="POST" action="{{ route('logout') }}" class="w-full">
                                @csrf
                                <flux:menu.item
                                    as="button"
                                    type="submit"
                                    icon="arrow-right-start-on-rectangle"
                                    class="w-full cursor-pointer"
                                    data-test="logout-button"
                                >
                                    {{ __('Log out') }}
                                </flux:menu.item>
                            </form>
                        </flux:menu>
                    </flux:dropdown>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-4xl px-6 py-12">
            {{ $slot }}
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
