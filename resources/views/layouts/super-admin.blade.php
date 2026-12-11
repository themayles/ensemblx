{{-- The super admin section: deliberately plain, unlike the rest of the app. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white font-mono text-sm text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100" data-test="super-admin-layout">
        <header class="border-b border-zinc-300 dark:border-zinc-700">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-6 py-3">
                <span class="font-bold">ensemblx / super admin</span>

                <nav class="flex items-center gap-6" aria-label="{{ __('Super admin') }}">
                    <a
                        href="{{ route('super-admin.ensembles') }}"
                        wire:navigate
                        @class(['underline' => request()->routeIs('super-admin.ensembles*'), 'hover:underline'])
                        data-test="super-admin-nav-ensembles"
                    >{{ __('Ensembles') }}</a>
                    <a
                        href="{{ route('super-admin.activity') }}"
                        wire:navigate
                        @class(['underline' => request()->routeIs('super-admin.activity'), 'hover:underline'])
                        data-test="super-admin-nav-activity"
                    >{{ __('Activity') }}</a>
                    <a
                        href="{{ route('super-admin.words') }}"
                        wire:navigate
                        @class(['underline' => request()->routeIs('super-admin.words'), 'hover:underline'])
                        data-test="super-admin-nav-words"
                    >{{ __('Words') }}</a>
                    <a
                        href="{{ route('super-admin.phrases') }}"
                        wire:navigate
                        @class(['underline' => request()->routeIs('super-admin.phrases'), 'hover:underline'])
                        data-test="super-admin-nav-phrases"
                    >{{ __('Phrases') }}</a>
                    <a href="{{ route('dashboard') }}" wire:navigate class="hover:underline" data-test="back-to-app">{{ __('Back to the app') }}</a>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-6 py-8">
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
