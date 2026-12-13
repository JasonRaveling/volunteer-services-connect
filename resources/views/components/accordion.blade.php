{{-- Accordion group (T-033 Part 3 #16, T-048 §4.18). Behaviour: resources/js/disclosure.js
     (data-disclosure="accordion"; inside [data-accordion] one item is open at a time,
     like today's data-bs-parent). Pass :single="false" to let several stay open.
     <x-accordion>
         <x-accordion.item id="dept-3" :level="3">
             <x-slot:title>Attendant <x-badge variant="warning">Assign congregations (2)</x-badge></x-slot:title>
             …
         </x-accordion.item>
     </x-accordion> --}}
@props(['single' => true])

<div @if ($single) data-accordion @endif
    {{ $attributes->class('tw:divide-y tw:divide-gray-200 tw:overflow-hidden tw:rounded-lg tw:bg-white tw:ring-1 tw:ring-gray-200 tw:dark:divide-gray-800 tw:dark:bg-gray-900 tw:dark:ring-gray-800') }}>
    {{ $slot }}
</div>
