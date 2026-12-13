{{-- Badge / status (T-033 Part 3 #10, T-048 §4.14): always has a text label, so colour is
     never the only cue; an optional 12px icon is decorative.
     <x-badge variant="success|danger|warning|neutral|accent" icon="on">On</x-badge>
     "secondary"/"primary" are accepted for the Bootstrap names still in config/ivs.php
     (color_ui_variant) until phase 5. --}}
@props(['variant' => 'neutral', 'icon' => null])

@php
    $colours = match ($variant) {
        'success' => 'tw:bg-green-50 tw:text-green-800 tw:ring-green-600/20 tw:dark:bg-green-950 tw:dark:text-green-300 tw:dark:ring-green-400/20',
        'danger' => 'tw:bg-red-50 tw:text-red-800 tw:ring-red-600/20 tw:dark:bg-red-950 tw:dark:text-red-300 tw:dark:ring-red-400/20',
        'warning' => 'tw:bg-amber-50 tw:text-amber-800 tw:ring-amber-600/20 tw:dark:bg-amber-950 tw:dark:text-amber-300 tw:dark:ring-amber-400/20',
        'accent', 'primary' => 'tw:bg-indigo-50 tw:text-indigo-700 tw:ring-indigo-700/10 tw:dark:bg-indigo-950 tw:dark:text-indigo-300 tw:dark:ring-indigo-400/30',
        default => 'tw:bg-gray-100 tw:text-gray-700 tw:ring-gray-500/10 tw:dark:bg-gray-800 tw:dark:text-gray-300 tw:dark:ring-gray-400/20',
    };
@endphp

<span {{ $attributes->class(['tw:inline-flex tw:items-center tw:gap-x-1 tw:rounded-md tw:px-2 tw:py-1 tw:text-xs tw:font-medium tw:ring-1 tw:ring-inset', $colours]) }}>
    @if ($icon)<x-icon :name="$icon" class="tw:size-3" />@endif{{ $slot }}
</span>
