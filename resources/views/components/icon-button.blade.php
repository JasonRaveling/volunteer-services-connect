{{-- Icon-only button or link, 32×32 (T-033 Part 3 #2, T-048 §4.5).
     <x-icon-button icon="delete" label="Delete Smith, John" variant="default|danger" href type>
     The accessible name is aria-label = label: make it unique on the page ("Edit {name}").
     Pass title="…" for a tooltip if wanted; it's never the only name. --}}
@props(['icon', 'label', 'variant' => 'default', 'href' => null, 'type' => 'button'])

@php
    $classes = 'inline-flex size-8 shrink-0 items-center justify-center rounded-md border-0 bg-transparent no-underline cursor-pointer transition-colors motion-reduce:transition-none disabled:cursor-not-allowed disabled:opacity-50 '
        .match ($variant) {
            'danger' => 'text-red-700 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950 dark:hover:text-red-400',
            'current' => 'text-current hover:bg-black/5 dark:hover:bg-white/10',
            default => 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white',
        };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" aria-label="{{ $label }}" {{ $attributes->class($classes) }}><x-icon :name="$icon" class="size-5" /></a>
@else
    <button type="{{ $type }}" aria-label="{{ $label }}" {{ $attributes->class($classes) }}><x-icon :name="$icon" class="size-5" /></button>
@endif
