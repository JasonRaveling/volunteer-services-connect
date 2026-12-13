{{-- Data table (T-033 Part 3 #9, T-048 §4.13). A real <table> with a caption (screen-reader
     only unless caption-visible), in a keyboard-scrollable region named by the caption, so
     a wide table scrolls inside itself at 320px instead of the page (1.4.10). `relative`
     on the region keeps sr-only text in cells from widening the page (the T-018 lesson).
     <x-table caption="Users" id="users">
         <x-slot:head><x-table.th>Name</x-table.th>…</x-slot:head>
         <tr class="…"><x-table.th scope="row">…</x-table.th><x-table.td>…</x-table.td></tr>
     </x-table>
     Rows: <x-table.row> gives the hover style. --}}
@props(['caption', 'id' => null, 'captionVisible' => false, 'head'])

@php
    $id ??= 'table-'.\Illuminate\Support\Str::slug((string) $caption);
@endphp

<div role="region" aria-labelledby="{{ $id }}-caption" tabindex="0"
    {{ $attributes->class('tw:relative tw:overflow-x-auto tw:rounded-lg tw:bg-white tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800') }}>
    <table id="{{ $id }}" class="tw:m-0 tw:min-w-full tw:border-collapse tw:divide-y tw:divide-gray-200 tw:dark:divide-gray-800">
        <caption id="{{ $id }}-caption" @class([
            'tw:sr-only' => ! $captionVisible,
            'tw:caption-top tw:px-4 tw:py-3 tw:text-left tw:text-base tw:font-semibold tw:text-gray-900 tw:sm:px-6 tw:dark:text-gray-100' => $captionVisible,
        ])>{{ $caption }}</caption>
        <thead class="tw:bg-gray-50 tw:dark:bg-gray-800">
            <tr>{{ $head }}</tr>
        </thead>
        <tbody class="tw:divide-y tw:divide-gray-200 tw:bg-white tw:dark:divide-gray-800 tw:dark:bg-gray-900">
            {{ $slot }}
        </tbody>
    </table>
</div>
