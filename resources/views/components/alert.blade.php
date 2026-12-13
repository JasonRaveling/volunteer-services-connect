{{-- Alert / flash message (T-033 Part 3 #6–7, T-048 §4.12): tinted, no border.
     <x-alert type="success|danger|warning|info" title="…" live dismissible>Body</x-alert>
     live: a flash after a redirect. role="status" (success/info) or role="alert"
     (danger/warning), so it's announced. Leave it off for notices that are part of the page.
     dismissible: a 32px "Close" button (resources/js/dismiss.js) that removes the alert and
     moves focus to the page's h1. Never auto-dismissed. An `actions` slot holds buttons
     (use <x-button size="sm">). --}}
@props(['type' => 'info', 'title' => null, 'live' => false, 'dismissible' => false, 'actions' => null])

@php
    $colours = match ($type) {
        'success' => 'bg-green-50 text-green-800 dark:bg-green-950 dark:text-green-300',
        'danger' => 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-300',
        'warning' => 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
        default => 'bg-sky-50 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    };
    $role = $live ? (in_array($type, ['danger', 'warning'], true) ? 'alert' : 'status') : null;
@endphp

<div @if ($role) role="{{ $role }}" @endif @if ($dismissible) data-dismissible @endif
    {{ $attributes->class(['flex items-start gap-3 rounded-md p-4', $colours]) }}>
    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="m-0 text-sm font-semibold">{{ $title }}</p>
        @endif
        <div @class(['text-sm', 'mt-1' => $title])>{{ $slot }}</div>
        @if ($actions)
            <div class="mt-3 flex flex-wrap gap-2">{{ $actions }}</div>
        @endif
    </div>
    @if ($dismissible)
        <x-icon-button icon="close" label="Close" variant="current" data-dismiss class="-my-1.5 -mr-1.5" />
    @endif
</div>
