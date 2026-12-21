{{-- Accordion group (T-033 Part 3 #16, T-048 §4.18). Behaviour: resources/js/disclosure.js
     (data-disclosure="accordion"; inside [data-accordion] one item is open at a time,
     like Bootstrap's old accordion "parent" option). Pass :single="false" to let several stay open.
     <x-accordion>
         <x-accordion.item id="dept-3" :level="3">
             <x-slot:title>Attendant <x-badge variant="warning">Assign congregations (2)</x-badge></x-slot:title>
             …
         </x-accordion.item>
     </x-accordion> --}}
{{-- No overflow-hidden here: it clipped the buttons' focus outline (T-072). The first and
     last buttons round their own corners instead, so the hover fill still fits the frame. --}}
@props(['single' => true])

<div @if ($single) data-accordion @endif
    {{ $attributes->class('divide-y divide-gray-200 rounded-lg bg-white ring-1 ring-gray-200 dark:divide-gray-800 dark:bg-gray-900 dark:ring-gray-800') }}>
    {{ $slot }}
</div>
