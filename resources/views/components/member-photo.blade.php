@props([
    'name',
    'url' => null,
    'size' => 'md',
])

{{-- A member's photo for their band, as a small circle. With no photo, their initials instead. --}}
@php
    $classes = match ($size) {
        'sm' => 'size-6 text-[0.625rem]',
        'lg' => 'size-14 text-lg',
        'xl' => 'size-24 text-2xl',
        default => 'size-8 text-xs',
    };

    $initials = \Illuminate\Support\Str::initials($name, true);
    $initials = \Illuminate\Support\Str::length($initials) > 1
        ? \Illuminate\Support\Str::substr($initials, 0, 1).\Illuminate\Support\Str::substr($initials, -1)
        : $initials;
@endphp

@if ($url)
    <img src="{{ $url }}" alt="" {{ $attributes->class([$classes, 'shrink-0 rounded-full object-cover']) }} data-test="member-photo" />
@else
    <span aria-hidden="true" {{ $attributes->class([$classes, 'inline-flex shrink-0 items-center justify-center rounded-full bg-orange-100 font-semibold text-orange-800 dark:bg-orange-950 dark:text-orange-200']) }} data-test="member-initials">{{ $initials }}</span>
@endif
