{{-- Button (T-033 Part 3 #1, T-048 §4.4). A <button>, or an <a> when href is given.
     <x-button variant="primary|secondary|danger|danger-secondary|link" size="md|sm" type="button|submit" href>
     danger-secondary: the secondary look with red text, for a destructive action that
     shouldn't be the loudest thing on the page (e.g. "Remove" in a list).
     Defaults to type="button" so Enter in a form never triggers it by accident (A-25).
     Disabled buttons always get the disabled attribute, never only a class. --}}
@props(['variant' => 'secondary', 'size' => 'md', 'type' => 'button', 'href' => null])

@php
    $base = $variant === 'link'
        ? 'tw:inline-flex tw:items-center tw:gap-x-1.5 tw:rounded-md tw:px-2 tw:py-1 tw:text-sm tw:font-semibold tw:no-underline tw:hover:underline tw:transition-colors tw:motion-reduce:transition-none tw:cursor-pointer tw:disabled:cursor-not-allowed tw:disabled:opacity-50'
        : 'tw:inline-flex tw:items-center tw:justify-center tw:gap-x-1.5 tw:rounded-md tw:border-0 tw:text-sm tw:font-semibold tw:no-underline tw:shadow-xs tw:transition-colors tw:motion-reduce:transition-none tw:cursor-pointer tw:disabled:cursor-not-allowed tw:disabled:opacity-50 '
            .($size === 'sm' ? 'tw:min-h-8 tw:px-2.5 tw:py-1.5' : 'tw:min-h-9 tw:px-3 tw:py-2');

    $colours = match ($variant) {
        'primary' => 'tw:bg-indigo-600 tw:text-white tw:hover:bg-indigo-500 tw:hover:text-white',
        'danger' => 'tw:bg-red-600 tw:text-white tw:hover:bg-red-700 tw:hover:text-white',
        'danger-secondary' => 'tw:bg-white tw:text-red-700 tw:ring-1 tw:ring-inset tw:ring-gray-300 tw:hover:bg-red-50 tw:hover:text-red-800 tw:dark:bg-gray-800 tw:dark:text-red-400 tw:dark:ring-gray-700 tw:dark:hover:bg-red-950 tw:dark:hover:text-red-300',
        'link' => 'tw:bg-transparent tw:border-0 tw:text-indigo-600 tw:hover:text-indigo-700 tw:dark:text-indigo-400 tw:dark:hover:text-indigo-300',
        default => 'tw:bg-white tw:text-gray-900 tw:ring-1 tw:ring-inset tw:ring-gray-300 tw:hover:bg-gray-50 tw:hover:text-gray-900 tw:dark:bg-gray-800 tw:dark:text-gray-100 tw:dark:ring-gray-700 tw:dark:hover:bg-gray-700 tw:dark:hover:text-gray-100',
    };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class([$base, $colours]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$base, $colours]) }}>{{ $slot }}</button>
@endif
