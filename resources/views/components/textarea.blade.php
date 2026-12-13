{{-- Labelled textarea: same wiring and look as <x-input> (T-033 Part 3 #3).
     <x-textarea name="notes" label="Notes (public)" :value="$volunteer?->notes" help="…" rows="4" /> --}}
@props(['name', 'label', 'id' => null, 'value' => null, 'help' => null, 'labelHidden' => false])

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
    <textarea id="{{ $id }}" name="{{ $name }}"
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('aria-describedby')->class([
            'tw:mt-1 tw:block tw:w-full tw:rounded-md tw:border tw:border-gray-500 tw:bg-white tw:px-3 tw:py-1.5 tw:text-base tw:text-gray-900 tw:placeholder:text-gray-500 tw:sm:text-sm/6',
            'tw:dark:bg-gray-900 tw:dark:text-gray-100 tw:dark:placeholder:text-gray-400',
            'tw:disabled:bg-gray-100 tw:disabled:text-gray-600 tw:dark:disabled:bg-gray-800 tw:dark:disabled:text-gray-400',
            'tw:aria-[invalid=true]:border-2 tw:aria-[invalid=true]:border-red-600 tw:dark:aria-[invalid=true]:border-red-400',
        ]) }}>{{ old($key, $value) }}</textarea>
    @if ($error)
        <p id="{{ $id }}-error" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-red-700 tw:dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
