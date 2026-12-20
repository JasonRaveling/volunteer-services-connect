{{-- Tab list (T-033 Part 3 #15, T-048 §4.17). Behaviour: resources/js/tabs.js (automatic
     activation, roving tabindex, arrows/Home/End). Put <x-tabs.tab>s in the slot and the
     <x-tabs.panel>s after it:
     <x-tabs label="Email type">
         <x-tabs.tab id="tab-boe" panel="panel-boe" selected>BOE</x-tabs.tab>
         <x-tabs.tab id="tab-ovs" panel="panel-ovs">Overseers</x-tabs.tab>
     </x-tabs>
     <x-tabs.panel id="panel-boe" tab="tab-boe" selected>…</x-tabs.panel>
     <x-tabs.panel id="panel-ovs" tab="tab-ovs">…</x-tabs.panel>
     The list wraps on narrow screens. It used to scroll sideways, but a scroll container
     clips the tabs' focus outline (T-072). --}}
@props(['label'])

<div role="tablist" aria-label="{{ $label }}" data-tabs
    {{ $attributes->class('-mb-px flex flex-wrap gap-x-8 border-b border-gray-200 dark:border-gray-800') }}>
    {{ $slot }}
</div>
