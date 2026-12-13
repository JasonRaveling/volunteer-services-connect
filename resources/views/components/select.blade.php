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
        'block text-sm/6 font-medium text-gray-900 dark:text-gray-100',
        'sr-only' => $labelHidden,
    ])>{{ $label }}</label>
    <div class="mt-1 flex items-stretch gap-2">
        <select id="{{ $id }}" name="{{ $name }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->except('aria-describedby')->class([
                'block min-h-9.5 w-full min-w-0 rounded-md border border-gray-500 bg-white px-3 py-1.5 text-base text-gray-900 sm:text-sm/6',
                'dark:bg-gray-900 dark:text-gray-100',
                'disabled:bg-gray-100 disabled:text-gray-600 dark:disabled:bg-gray-800 dark:disabled:text-gray-400',
                'aria-[invalid=true]:border-2 aria-[invalid=true]:border-red-600 dark:aria-[invalid=true]:border-red-400',
            ]) }}>{{ $slot }}</select>
        {{ $after }}
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 mb-0 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
