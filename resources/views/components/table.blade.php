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
    {{ $attributes->class('relative overflow-x-auto rounded-lg bg-white ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800') }}>
    <table id="{{ $id }}" class="m-0 min-w-full border-collapse divide-y divide-gray-200 dark:divide-gray-800">
        <caption id="{{ $id }}-caption" @class([
            'sr-only' => ! $captionVisible,
            'caption-top px-4 py-3 text-left text-base font-semibold text-gray-900 sm:px-6 dark:text-gray-100' => $captionVisible,
        ])>{{ $caption }}</caption>
        <thead class="bg-gray-50 dark:bg-gray-800">
            <tr>{{ $head }}</tr>
        </thead>
        <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-800 dark:bg-gray-900">
            {{ $slot }}
        </tbody>
    </table>
</div>
