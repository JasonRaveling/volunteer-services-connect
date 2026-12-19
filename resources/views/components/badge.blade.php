{{-- Badge / status (T-033 Part 3 #10, T-048 §4.14): always has a text label, so colour is
     never the only cue; an optional 12px icon is decorative.
     <x-badge variant="success|danger|warning|neutral|accent" icon="on">On</x-badge>
     Volunteer statuses name their variant in config/ivs.php (statuses.*.badge_variant). --}}
@props(['variant' => 'neutral', 'icon' => null])

@php
    $colours = match ($variant) {
        'success' => 'bg-green-50 text-green-800 ring-green-600/20 dark:bg-green-950 dark:text-green-300 dark:ring-green-400/20',
        'danger' => 'bg-red-50 text-red-800 ring-red-600/20 dark:bg-red-950 dark:text-red-300 dark:ring-red-400/20',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-950 dark:text-amber-300 dark:ring-amber-400/20',
        'accent' => 'bg-indigo-50 text-indigo-700 ring-indigo-700/10 dark:bg-indigo-950 dark:text-indigo-300 dark:ring-indigo-400/30',
        default => 'bg-gray-100 text-gray-700 ring-gray-500/10 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-400/20',
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-x-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset', $colours]) }}>
    @if ($icon)<x-icon :name="$icon" class="size-3" />@endif{{ $slot }}
</span>
