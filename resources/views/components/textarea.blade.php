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
        'block text-sm/6 font-medium text-gray-900 dark:text-gray-100',
        'sr-only' => $labelHidden,
    ])>{{ $label }}</label>
    <textarea id="{{ $id }}" name="{{ $name }}"
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('aria-describedby')->class([
            'mt-1 block w-full rounded-md border border-gray-500 bg-white px-3 py-1.5 text-base text-gray-900 placeholder:text-gray-500 sm:text-sm/6',
            'dark:bg-gray-900 dark:text-gray-100 dark:placeholder:text-gray-400',
            'disabled:bg-gray-100 disabled:text-gray-600 dark:disabled:bg-gray-800 dark:disabled:text-gray-400',
            'aria-[invalid=true]:border-2 aria-[invalid=true]:border-red-600 dark:aria-[invalid=true]:border-red-400',
        ]) }}>{{ old($key, $value) }}</textarea>
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 mb-0 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
