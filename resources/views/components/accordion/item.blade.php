{{-- One accordion item: a heading (level fits the page outline) wrapping a button with
     aria-expanded/aria-controls, and a labelled region. The chevron turns only without
     prefers-reduced-motion. autofocus: focus the button on load (e.g. returning to an
     item the user left from, T-036). --}}
@props(['id', 'title', 'level' => 3, 'open' => false, 'autofocus' => false])

@php $tag = 'h'.max(2, min(6, (int) $level)); @endphp

<div {{ $attributes }}>
    <{{ $tag }} class="tw:m-0">
        <button type="button" id="{{ $id }}-button" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $id }}" data-disclosure="accordion" @if ($autofocus) autofocus @endif
            class="tw:group tw:flex tw:w-full tw:cursor-pointer tw:items-center tw:justify-between tw:gap-4 tw:border-0 tw:bg-transparent tw:px-4 tw:py-4 tw:text-left tw:text-base tw:font-semibold tw:text-gray-900 tw:hover:bg-gray-50 tw:sm:px-6 tw:dark:text-gray-100 tw:dark:hover:bg-gray-800">
            <span class="tw:flex tw:flex-wrap tw:items-center tw:gap-2">{{ $title }}</span>
            <x-icon name="expand" class="tw:size-5 tw:shrink-0 tw:text-gray-600 tw:transition-transform tw:duration-200 tw:group-aria-expanded:rotate-180 tw:motion-reduce:transition-none tw:dark:text-gray-400" />
        </button>
    </{{ $tag }}>
    <div id="{{ $id }}" role="region" aria-labelledby="{{ $id }}-button" data-state="{{ $open ? 'open' : 'closed' }}" @unless ($open) hidden @endunless
        class="tw:px-4 tw:pb-5 tw:text-sm tw:text-gray-700 tw:sm:px-6 tw:dark:text-gray-300">
        {{ $slot }}
    </div>
</div>
