<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <div class="flex min-h-svh flex-col items-center justify-center gap-8 px-6 py-12 text-center">
            <x-app-logo class="text-5xl" />

            <flux:text class="max-w-md text-xl">{{ __('A friendly home for your band, orchestra or ensemble.') }}</flux:text>

            <div class="flex flex-wrap items-center justify-center gap-3">
                @auth
                    <flux:button variant="primary" :href="route('dashboard')">{{ __('Go to your home') }}</flux:button>
                @else
                    <flux:button variant="primary" :href="route('login')">{{ __('Log in') }}</flux:button>

                    @if (Route::has('register'))
                        <flux:button :href="route('register')">{{ __('Create an account') }}</flux:button>
                    @endif
                @endauth
            </div>
        </div>

        @fluxScripts
    </body>
</html>
