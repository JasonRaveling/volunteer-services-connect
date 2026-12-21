{{-- One accordion item: a heading (level fits the page outline) wrapping a button with
     aria-expanded/aria-controls, and a labelled region. The chevron turns only without
     prefers-reduced-motion. autofocus: focus the button on load (e.g. returning to an
     item the user left from, T-036). --}}
@props(['id', 'title', 'level' => 3, 'open' => false, 'autofocus' => false])

@php $tag = 'h'.max(2, min(6, (int) $level)); @endphp

<div {{ $attributes->class('group/item') }}>
    <{{ $tag }} class="m-0">
        <button type="button" id="{{ $id }}-button" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $id }}" data-disclosure="accordion" @if ($autofocus) autofocus @endif
            class="group flex w-full cursor-pointer items-center justify-between gap-4 border-0 bg-transparent px-4 py-4 group-first/item:rounded-t-lg group-last/item:not-aria-expanded:rounded-b-lg text-left text-base font-semibold text-gray-900 hover:bg-gray-50 sm:px-6 dark:text-gray-100 dark:hover:bg-gray-800">
            <span class="flex flex-wrap items-center gap-2">{{ $title }}</span>
            <x-icon name="expand" class="size-5 shrink-0 text-gray-600 transition-transform duration-200 group-aria-expanded:rotate-180 motion-reduce:transition-none dark:text-gray-400" />
        </button>
    </{{ $tag }}>
    <div id="{{ $id }}" role="region" aria-labelledby="{{ $id }}-button" data-state="{{ $open ? 'open' : 'closed' }}" @unless ($open) hidden @endunless
        class="px-4 pb-5 text-sm text-gray-700 sm:px-6 dark:text-gray-300">
        {{ $slot }}
    </div>
</div>
