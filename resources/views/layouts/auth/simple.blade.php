<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <div class="flex min-h-svh flex-col items-center justify-center gap-8 px-4 py-12 sm:px-6">
            <x-app-logo wire:navigate class="text-3xl" />

            <div class="w-full max-w-md rounded-3xl border border-zinc-200/70 bg-white p-5 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
