<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @php
                $currentEnsemble = auth()->user()->currentEnsemble();
                $ensembles = auth()->user()->activeEnsembles()->orderBy('name')->get();
            @endphp

            @if ($ensembles->count() > 1)
                <flux:dropdown position="bottom" align="start" data-test="ensemble-switcher">
                    <flux:button variant="ghost" icon-trailing="chevron-up-down" class="w-full justify-between! truncate">
                        {{ $currentEnsemble->name }}
                    </flux:button>

                    <flux:menu>
                        @foreach ($ensembles as $ensemble)
                            <form method="POST" action="{{ route('ensembles.switch', $ensemble) }}" class="w-full">
                                @csrf
                                <flux:menu.item
                                    as="button"
                                    type="submit"
                                    :icon="$ensemble->is($currentEnsemble) ? 'check' : null"
                                    class="w-full cursor-pointer"
                                >
                                    {{ $ensemble->name }}
                                </flux:menu.item>
                            </form>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @elseif ($currentEnsemble)
                <flux:heading class="truncate px-2" data-test="ensemble-name">{{ $currentEnsemble->name }}</flux:heading>
            @endif

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @if ($currentEnsemble && auth()->user()->can('administer', $currentEnsemble))
                    <flux:sidebar.group expandable icon="shield-check" :heading="__('Admin')" class="grid" data-test="admin-menu">
                        <flux:sidebar.item :href="route('ensembles.admin.index', $currentEnsemble)" :current="request()->routeIs('ensembles.admin.index')" wire:navigate>
                            {{ __('Overview') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item :href="route('ensembles.admin.members', $currentEnsemble)" :current="request()->routeIs('ensembles.admin.members*')" wire:navigate>
                            {{ __('Members') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @can('super-admin')
                    <flux:sidebar.group expandable icon="key" :heading="__('Super admin')" class="grid" data-test="super-admin-menu">
                        <flux:sidebar.item :href="route('super-admin.ensembles')" :current="request()->routeIs('super-admin.ensembles')" wire:navigate>
                            {{ __('All ensembles') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item :href="route('super-admin.members')" :current="request()->routeIs('super-admin.members')" wire:navigate>
                            {{ __('All members') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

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
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
