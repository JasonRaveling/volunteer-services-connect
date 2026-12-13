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
    {{ $attributes->class('overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800') }}>
    @if ($title)
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-4 sm:px-6 dark:border-gray-800">
            <{{ $tag }} id="{{ $id }}-title" class="m-0 text-base font-semibold text-gray-900 dark:text-gray-100">{{ $title }}</{{ $tag }}>
            @if ($actions)
                <div class="flex flex-wrap gap-2">{{ $actions }}</div>
            @endif
        </div>
    @endif
    <div @class(['px-4 py-5 sm:p-6' => ! $flush])>{{ $slot }}</div>
</{{ $title ? 'section' : 'div' }}>
