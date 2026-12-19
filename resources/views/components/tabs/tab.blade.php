{{-- One tab for <x-tabs>. Selected: 2px indigo bar + colour (not colour alone). In forced
     colours the bar is Highlight on the selected tab and Canvas (invisible) on the others (T-047). --}}
@props(['id', 'panel', 'selected' => false])

<button type="button" role="tab" id="{{ $id }}" aria-controls="{{ $panel }}" aria-selected="{{ $selected ? 'true' : 'false' }}" tabindex="{{ $selected ? '0' : '-1' }}"
    {{ $attributes->class('shrink-0 cursor-pointer whitespace-nowrap border-0 border-b-2 border-solid border-transparent bg-transparent px-1 py-4 text-sm font-medium text-gray-600 hover:border-gray-300 hover:text-gray-900 dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-white aria-selected:border-indigo-600 aria-selected:text-indigo-600 dark:aria-selected:border-indigo-400 dark:aria-selected:text-indigo-400 transition-colors motion-reduce:transition-none forced-colors:border-[Canvas] forced-colors:aria-selected:border-[Highlight]') }}>{{ $slot }}</button>
