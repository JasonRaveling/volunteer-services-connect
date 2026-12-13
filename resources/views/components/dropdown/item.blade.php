{{-- Dropdown item, ≥ 36px tall: a link (href) or a button (e.g. Sign out with form="…",
     theme items with aria-pressed). current: the page you're on (aria-current="page" + bold,
     so not colour alone). Buttons with aria-pressed get the selected style and a trailing
     check icon. --}}
@props(['href' => null, 'type' => 'button', 'current' => false, 'icon' => null])

@php
    $classes = 'tw:group tw:flex tw:w-full tw:min-h-9 tw:items-center tw:gap-x-2 tw:border-0 tw:bg-transparent tw:px-4 tw:py-2 tw:text-left tw:text-sm tw:text-gray-700 tw:no-underline tw:cursor-pointer tw:hover:bg-gray-100 tw:hover:text-gray-900 tw:dark:text-gray-300 tw:dark:hover:bg-gray-700 tw:dark:hover:text-white '
        .'tw:aria-[current=page]:font-semibold tw:aria-[current=page]:text-indigo-700 tw:dark:aria-[current=page]:text-indigo-300 '
        .'tw:aria-pressed:bg-indigo-50 tw:aria-pressed:font-semibold tw:aria-pressed:text-indigo-700 tw:dark:aria-pressed:bg-indigo-950 tw:dark:aria-pressed:text-indigo-300';
    $pressable = $attributes->has('aria-pressed');
@endphp

@if ($href !== null)
    <a href="{{ $href }}" @if ($current) aria-current="page" @endif {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" class="tw:size-5" />@endif
        <span class="tw:flex-1">{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" class="tw:size-5" />@endif
        <span class="tw:flex-1">{{ $slot }}</span>
        @if ($pressable)<x-icon name="selected" class="tw:hidden tw:size-5 tw:group-aria-pressed:block" />@endif
    </button>
@endif
