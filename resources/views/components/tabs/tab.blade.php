{{-- One tab for <x-tabs>. Selected: 2px indigo bar + colour (not colour alone). --}}
@props(['id', 'panel', 'selected' => false])

<button type="button" role="tab" id="{{ $id }}" aria-controls="{{ $panel }}" aria-selected="{{ $selected ? 'true' : 'false' }}" tabindex="{{ $selected ? '0' : '-1' }}"
    {{ $attributes->class('tw:shrink-0 tw:cursor-pointer tw:whitespace-nowrap tw:border-0 tw:border-b-2 tw:border-solid tw:border-transparent tw:bg-transparent tw:px-1 tw:py-4 tw:text-sm tw:font-medium tw:text-gray-600 tw:hover:border-gray-300 tw:hover:text-gray-900 tw:dark:text-gray-400 tw:dark:hover:border-gray-600 tw:dark:hover:text-white tw:aria-selected:border-indigo-600 tw:aria-selected:text-indigo-600 tw:dark:aria-selected:border-indigo-400 tw:dark:aria-selected:text-indigo-400 tw:transition-colors tw:motion-reduce:transition-none') }}>{{ $slot }}</button>
