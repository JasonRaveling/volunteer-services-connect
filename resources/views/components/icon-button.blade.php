{{-- Icon-only button or link, 32×32 (T-033 Part 3 #2, T-048 §4.5).
     <x-icon-button icon="delete" label="Delete Smith, John" variant="default|danger" href type>
     The accessible name is aria-label = label: make it unique on the page ("Edit {name}").
     Pass title="…" for a tooltip if wanted; it's never the only name. --}}
@props(['icon', 'label', 'variant' => 'default', 'href' => null, 'type' => 'button'])

@php
    $classes = 'tw:inline-flex tw:size-8 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-md tw:border-0 tw:bg-transparent tw:no-underline tw:cursor-pointer tw:transition-colors tw:motion-reduce:transition-none tw:disabled:cursor-not-allowed tw:disabled:opacity-50 '
        .match ($variant) {
            'danger' => 'tw:text-red-700 tw:hover:bg-red-50 tw:hover:text-red-700 tw:dark:text-red-400 tw:dark:hover:bg-red-950 tw:dark:hover:text-red-400',
            'current' => 'tw:text-current tw:hover:bg-black/5 tw:dark:hover:bg-white/10',
            default => 'tw:text-gray-600 tw:hover:bg-gray-100 tw:hover:text-gray-900 tw:dark:text-gray-400 tw:dark:hover:bg-gray-800 tw:dark:hover:text-white',
        };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" aria-label="{{ $label }}" {{ $attributes->class($classes) }}><x-icon :name="$icon" class="tw:size-5" /></a>
@else
    <button type="{{ $type }}" aria-label="{{ $label }}" {{ $attributes->class($classes) }}><x-icon :name="$icon" class="tw:size-5" /></button>
@endif
