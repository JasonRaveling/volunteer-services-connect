{{-- Dropdown item, ≥ 36px tall: a link (href) or a button (e.g. Sign out with form="…",
     theme items with aria-pressed). current: the page you're on (aria-current="page" + bold,
     so not colour alone). Buttons with aria-pressed get the selected style and a trailing
     check icon. --}}
@props(['href' => null, 'type' => 'button', 'current' => false, 'icon' => null])

@php
    $classes = 'group flex w-full min-h-9 items-center gap-x-2 border-0 bg-transparent px-4 py-2 text-left text-sm text-gray-700 no-underline cursor-pointer hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white '
        .'aria-[current=page]:font-semibold aria-[current=page]:text-indigo-700 dark:aria-[current=page]:text-indigo-300 '
        .'aria-pressed:bg-indigo-50 aria-pressed:font-semibold aria-pressed:text-indigo-700 dark:aria-pressed:bg-indigo-950 dark:aria-pressed:text-indigo-300';
    $pressable = $attributes->has('aria-pressed');
@endphp

@if ($href !== null)
    <a href="{{ $href }}" @if ($current) aria-current="page" @endif {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" class="size-5" />@endif
        <span class="flex-1">{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" class="size-5" />@endif
        <span class="flex-1">{{ $slot }}</span>
        @if ($pressable)<x-icon name="selected" class="hidden size-5 group-aria-pressed:block" />@endif
    </button>
@endif
