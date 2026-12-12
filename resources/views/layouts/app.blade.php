<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        @if (\App\Support\Impersonation::active())
            <div class="bg-amber-300 text-amber-950" data-test="impersonation-banner">
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm sm:px-6 lg:px-10">
                    <p>
                        {!! __('You\'re signed in as <strong>:name</strong>. Anything you do is real, and it\'s logged under your name.', ['name' => e(auth()->user()->name)]) !!}
                    </p>

                    <form method="POST" action="{{ route('impersonate.stop') }}">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded-full bg-amber-950 px-4 py-1.5 font-semibold text-white hover:bg-amber-900" data-test="impersonation-stop">
                            {{ __('Stop') }}
                        </button>
                    </form>
                </div>
            </div>
        @endif

        {{-- One top bar: logo, the section links, then the band and your menu. On a phone the links drop to their own row. --}}
        <header class="border-b border-zinc-200/70 bg-canvas/90 dark:border-zinc-800 dark:bg-zinc-900/90">
            @php
                $currentEnsemble = auth()->user()->currentEnsemble();
                $myEnsembles = auth()->user()->openEnsembles()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

                // Your own profile page counts as Profile, not Ensemble.
                $viewedMembership = request()->route('membership');
                $viewedUserId = $viewedMembership instanceof \App\Models\Membership
                    ? $viewedMembership->user_id
                    : (is_numeric($viewedMembership) ? \App\Models\Membership::whereKey($viewedMembership)->value('user_id') : null);
                $onOwnProfile = request()->routeIs('member-profile*')
                    || (request()->routeIs('ensemble.members.show') && (int) $viewedUserId === (int) auth()->id());

                $sections = [
                    ['label' => __('Home'), 'icon' => 'home', 'route' => 'dashboard', 'current' => request()->routeIs('dashboard'), 'show' => true],
                    ['label' => $currentEnsemble?->short_name ?: __('Ensemble'), 'icon' => 'user-group', 'route' => 'ensemble', 'current' => (request()->routeIs('ensemble*') || request()->routeIs('events*')) && ! $onOwnProfile, 'show' => $currentEnsemble !== null],
                    ['label' => __(':Ensemble Admin', ['ensemble' => $currentEnsemble?->word() ?? 'ensemble']), 'icon' => 'clipboard-document-list', 'route' => 'admin', 'current' => request()->routeIs('admin*'), 'show' => $currentEnsemble !== null && auth()->user()->can('viewAdmin', $currentEnsemble)],
                    ['label' => __('Profile'), 'icon' => 'user', 'route' => 'member-profile', 'current' => $onOwnProfile, 'show' => $currentEnsemble !== null],
                ];
            @endphp

            <div class="flex flex-wrap items-center gap-x-3 px-4 pt-3 sm:flex-nowrap sm:gap-x-6 sm:px-6 sm:py-3 lg:px-10">
                <x-app-logo :href="route('dashboard')" wire:navigate class="shrink-0 text-xl! sm:text-2xl!" data-test="home-link" />

                <nav class="order-last -mx-1 w-full py-2 sm:order-none sm:mx-0 sm:w-auto sm:min-w-0 sm:flex-1 sm:py-0" aria-label="{{ __('Main') }}" data-test="main-nav">
                    <div class="flex items-center gap-1 overflow-x-auto sm:gap-2">
                        @foreach ($sections as $section)
                            @continue (! $section['show'])

                            @php $isCurrent = $section['current']; @endphp

                            <a
                                href="{{ route($section['route']) }}"
                                wire:navigate
                                @if ($isCurrent) aria-current="page" @endif
                                @class([
                                    // On a phone: no icons and thumb sized (44px) pills, so every section fits on one row.
                                    'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full px-3 text-sm font-medium whitespace-nowrap transition sm:min-h-0 sm:px-4 sm:py-2',
                                    'bg-accent/10 text-accent-content' => $isCurrent,
                                    'text-zinc-600 hover:bg-zinc-900/5 hover:text-zinc-900 dark:text-white/70 dark:hover:bg-white/10 dark:hover:text-white' => ! $isCurrent,
                                ])
                                data-test="nav-{{ $section['route'] }}"
                            >
                                <flux:icon :name="$section['icon']" variant="mini" class="hidden size-4 sm:block" />
                                {{ $section['label'] }}
                            </a>
                        @endforeach
                        </div>
                </nav>

                {{-- On a phone this row must fit 390px: the band name shortens and the menu shows only the face. --}}
                <div class="ml-auto flex min-w-0 items-center gap-2 sm:gap-4">
                    @if ($currentEnsemble?->logo_path)
                        <img src="{{ $currentEnsemble->logoUrl() }}" alt="" class="-mr-1 size-8 shrink-0 rounded-lg object-contain sm:-mr-2" data-test="ensemble-logo" />
                    @endif

                    @if ($currentEnsemble && $myEnsembles->count() > 1)
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" icon:trailing="chevron-down" class="max-w-32 min-w-0 font-medium! text-zinc-500! sm:max-w-56 dark:text-white/80!" data-test="ensemble-menu-button">
                                <span class="truncate" data-test="current-ensemble">{{ $currentEnsemble->name }}</span>
                            </flux:button>

                            <flux:menu>
                                <div class="px-2 py-1.5">
                                    <flux:text>{{ __('Your ensembles') }}</flux:text>
                                </div>

                                <flux:menu.separator />

                                @foreach ($myEnsembles as $ensemble)
                                    @if ($ensemble->is($currentEnsemble))
                                        <flux:menu.item icon:trailing="check" data-test="ensemble-option-current">
                                            {{ $ensemble->name }}
                                        </flux:menu.item>
                                    @else
                                        <form method="POST" action="{{ route('ensembles.switch', $ensemble) }}" class="w-full">
                                            @csrf
                                            <flux:menu.item
                                                as="button"
                                                type="submit"
                                                class="w-full cursor-pointer"
                                                data-test="ensemble-option"
                                            >
                                                {{ $ensemble->name }}
                                            </flux:menu.item>
                                        </form>
                                    @endif
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @elseif ($currentEnsemble)
                        <span class="max-w-32 min-w-0 truncate text-sm font-medium text-zinc-500 sm:max-w-56 dark:text-white/80" data-test="current-ensemble">
                            {{ $currentEnsemble->name }}
                        </span>
                    @endif

                    <flux:dropdown position="bottom" align="end">
                        <flux:profile
                            :name="auth()->user()->name"
                            :initials="auth()->user()->initials()"
                            icon:trailing="chevron-down"
                            class="shrink-0 [&>span]:hidden sm:[&>span]:inline"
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

                            @can('super-admin')
                                <flux:menu.item :href="route('super-admin.home')" icon="shield-check" data-test="super-admin-link">
                                    {{ __('Super admin') }}
                                </flux:menu.item>
                            @endcan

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


        <main class="sm:px-6 sm:py-8 lg:px-10" data-test="page-main">
            {{-- One white sheet per page, on the cream background. Full width with side margins (Richard chose full screen); edge to edge on phones. Text keeps its own reading width. --}}
            <div class="sheet min-h-[60vh] bg-white px-4 py-6 sm:rounded-2xl sm:px-10 sm:py-12 lg:px-16 dark:bg-zinc-800" data-test="page-sheet">
                {{ $slot }}
            </div>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
