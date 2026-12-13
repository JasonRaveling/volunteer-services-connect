{{-- Labelled text field (T-033 Part 3 #3, T-048 §4.6–7).
     <x-input name="email" label="Email address" type="email" :value="$user->email" help="…" required autocomplete="email" />
     The label is always rendered (label-hidden="true" keeps it for screen readers only, e.g. a
     search box with a visible button). The error comes from $errors for this name, sets
     aria-invalid and goes first in aria-describedby, before the help text. old() refills
     the value, except for passwords. error-text replaces the validation message with your
     own when there is an error. Other attributes go on the <input>. --}}
@props(['name', 'label', 'type' => 'text', 'id' => null, 'value' => null, 'help' => null, 'labelHidden' => false, 'full' => true, 'errorText' => null])

@php
    $key = \App\View\FormField::key($name);
    $id ??= \App\View\FormField::id($name);
    $error = \App\View\FormField::error($errors ?? null, $key);
    $error = $error !== null && $errorText !== null ? $errorText : $error;
    $describedBy = \App\View\FormField::describedBy($id, $error, $help, $attributes->get('aria-describedby'));
    $value = $type === 'password' ? null : old($key, $value);
@endphp

<div>
    <label for="{{ $id }}" @class([
        'tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100',
        'tw:sr-only' => $labelHidden,
    ])>{{ $label }}</label>
    <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}"
        @if ($value !== null) value="{{ $value }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('aria-describedby')->class([
            'tw:mt-1 tw:block tw:rounded-md tw:border tw:border-gray-500 tw:bg-white tw:px-3 tw:py-1.5 tw:text-base tw:text-gray-900 tw:placeholder:text-gray-500 tw:sm:text-sm/6',
            'tw:dark:bg-gray-900 tw:dark:text-gray-100 tw:dark:placeholder:text-gray-400',
            'tw:disabled:bg-gray-100 tw:disabled:text-gray-600 tw:dark:disabled:bg-gray-800 tw:dark:disabled:text-gray-400',
            'tw:read-only:bg-gray-50 tw:dark:read-only:bg-gray-800',
            'tw:aria-[invalid=true]:border-2 tw:aria-[invalid=true]:border-red-600 tw:dark:aria-[invalid=true]:border-red-400',
            'tw:w-full' => $full,
        ]) }}>
    @if ($error)
        <p id="{{ $id }}-error" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-red-700 tw:dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
