{{-- Labelled native select (T-048 §4.8: input classes, native arrow, popup themed by
     color-scheme). Options go in the slot, so pages keep @selected(old(…)) logic:
     <x-select name="status" label="Status" required> <option …>…</option> </x-select>
     An `after` slot sits next to the select in the same row (e.g. the quick-add button).
     min-h-9.5 (38px): browsers ignore line-height on a native select, so without it the
     select is ~3px shorter than <x-input> and labels in a bottom-aligned row don't line up
     (T-046 groundwork). A minimum, so larger text still grows it. --}}
@props(['name', 'label', 'id' => null, 'help' => null, 'labelHidden' => false, 'after' => null])

@php
    $key = \App\View\FormField::key($name);
    $id ??= \App\View\FormField::id($name);
    $error = \App\View\FormField::error($errors ?? null, $key);
    $describedBy = \App\View\FormField::describedBy($id, $error, $help, $attributes->get('aria-describedby'));
@endphp

<div>
    <label for="{{ $id }}" @class([
        'tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100',
        'tw:sr-only' => $labelHidden,
    ])>{{ $label }}</label>
    <div class="tw:mt-1 tw:flex tw:items-stretch tw:gap-2">
        <select id="{{ $id }}" name="{{ $name }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->except('aria-describedby')->class([
                'tw:block tw:min-h-9.5 tw:w-full tw:min-w-0 tw:rounded-md tw:border tw:border-gray-500 tw:bg-white tw:px-3 tw:py-1.5 tw:text-base tw:text-gray-900 tw:sm:text-sm/6',
                'tw:dark:bg-gray-900 tw:dark:text-gray-100',
                'tw:disabled:bg-gray-100 tw:disabled:text-gray-600 tw:dark:disabled:bg-gray-800 tw:dark:disabled:text-gray-400',
                'tw:aria-[invalid=true]:border-2 tw:aria-[invalid=true]:border-red-600 tw:dark:aria-[invalid=true]:border-red-400',
            ]) }}>{{ $slot }}</select>
        {{ $after }}
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-red-700 tw:dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
