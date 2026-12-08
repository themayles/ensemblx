@props([
    'href' => null,
])

<a href="{{ $href ?? route('home') }}" {{ $attributes->class('inline-flex items-center text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white') }}>
    {{ config('app.name', 'ensemblx') }}<span class="text-accent">.</span>
</a>
