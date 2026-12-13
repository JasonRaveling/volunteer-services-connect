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
        'success' => 'tw:bg-green-50 tw:text-green-800 tw:dark:bg-green-950 tw:dark:text-green-300',
        'danger' => 'tw:bg-red-50 tw:text-red-800 tw:dark:bg-red-950 tw:dark:text-red-300',
        'warning' => 'tw:bg-amber-50 tw:text-amber-800 tw:dark:bg-amber-950 tw:dark:text-amber-300',
        default => 'tw:bg-sky-50 tw:text-sky-800 tw:dark:bg-sky-950 tw:dark:text-sky-300',
    };
    $role = $live ? (in_array($type, ['danger', 'warning'], true) ? 'alert' : 'status') : null;
@endphp

<div @if ($role) role="{{ $role }}" @endif @if ($dismissible) data-dismissible @endif
    {{ $attributes->class(['tw:flex tw:items-start tw:gap-3 tw:rounded-md tw:p-4', $colours]) }}>
    <div class="tw:min-w-0 tw:flex-1">
        @if ($title)
            <p class="tw:m-0 tw:text-sm tw:font-semibold">{{ $title }}</p>
        @endif
        <div @class(['tw:text-sm', 'tw:mt-1' => $title])>{{ $slot }}</div>
        @if ($actions)
            <div class="tw:mt-3 tw:flex tw:flex-wrap tw:gap-2">{{ $actions }}</div>
        @endif
    </div>
    @if ($dismissible)
        <x-icon-button icon="close" label="Close" variant="current" data-dismiss class="tw:-my-1.5 tw:-mr-1.5" />
    @endif
</div>
