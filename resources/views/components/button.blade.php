{{-- Button (T-033 Part 3 #1, T-048 §4.4). A <button>, or an <a> when href is given.
     <x-button variant="primary|secondary|danger|danger-secondary|link" size="md|sm" type="button|submit" href>
     danger-secondary: the secondary look with red text, for a destructive action that
     shouldn't be the loudest thing on the page (e.g. "Remove" in a list).
     Defaults to type="button" so Enter in a form never triggers it by accident (A-25).
     Disabled buttons always get the disabled attribute, never only a class.
     Every non-link button has a 1px border (transparent on filled ones, gray on secondary;
     the colour lives in the variant only, since two border-colour utilities clash)
     instead of a ring shadow: forced-colors mode drops backgrounds and shadows but draws
     borders, so buttons keep their boundary there (T-047). Padding is 1px less to match. --}}
@props(['variant' => 'secondary', 'size' => 'md', 'type' => 'button', 'href' => null])

@php
    $base = $variant === 'link'
        ? 'inline-flex items-center gap-x-1.5 rounded-md px-2 py-1 text-sm font-semibold no-underline hover:underline transition-colors motion-reduce:transition-none cursor-pointer disabled:cursor-not-allowed disabled:opacity-50'
        : 'inline-flex items-center justify-center gap-x-1.5 rounded-md border border-solid text-sm font-semibold no-underline shadow-xs transition-colors motion-reduce:transition-none cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 '
            .($size === 'sm' ? 'min-h-8 px-[9px] py-[5px]' : 'min-h-9 px-[11px] py-[7px]');

    $colours = match ($variant) {
        'primary' => 'border-transparent bg-indigo-600 text-white hover:bg-indigo-500 hover:text-white',
        'danger' => 'border-transparent bg-red-600 text-white hover:bg-red-700 hover:text-white',
        'danger-secondary' => 'border-gray-300 bg-white text-red-700 hover:bg-red-50 hover:text-red-800 dark:border-gray-700 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-red-950 dark:hover:text-red-300',
        'link' => 'bg-transparent border-0 text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300',
        default => 'border-gray-300 bg-white text-gray-900 hover:bg-gray-50 hover:text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:hover:text-gray-100',
    };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class([$base, $colours]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$base, $colours]) }}>{{ $slot }}</button>
@endif
