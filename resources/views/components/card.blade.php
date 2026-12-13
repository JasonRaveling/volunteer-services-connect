{{-- Card / panel (T-033 Part 3 #8, T-048 §4.11).
     <x-card title="Two-factor sign-in" :level="2" id="two-factor">…</x-card>
     With a title it's a <section aria-labelledby> and the heading level fits the page
     outline (default h2). `actions` slot: buttons at the right of the header. flush: no
     body padding (e.g. a table inside). --}}
@props(['title' => null, 'level' => 2, 'id' => null, 'flush' => false, 'actions' => null])

@php
    $id ??= $title ? 'card-'.\Illuminate\Support\Str::slug((string) $title) : null;
    $tag = 'h'.max(2, min(6, (int) $level));
@endphp

<{{ $title ? 'section' : 'div' }} @if ($title) aria-labelledby="{{ $id }}-title" @endif
    {{ $attributes->class('tw:overflow-hidden tw:rounded-lg tw:bg-white tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800') }}>
    @if ($title)
        <div class="tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-2 tw:border-b tw:border-gray-200 tw:px-4 tw:py-4 tw:sm:px-6 tw:dark:border-gray-800">
            <{{ $tag }} id="{{ $id }}-title" class="tw:m-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">{{ $title }}</{{ $tag }}>
            @if ($actions)
                <div class="tw:flex tw:flex-wrap tw:gap-2">{{ $actions }}</div>
            @endif
        </div>
    @endif
    <div @class(['tw:px-4 tw:py-5 tw:sm:p-6' => ! $flush])>{{ $slot }}</div>
</{{ $title ? 'section' : 'div' }}>
