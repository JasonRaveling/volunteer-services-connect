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
        'block text-sm/6 font-medium text-gray-900 dark:text-gray-100',
        'sr-only' => $labelHidden,
    ])>{{ $label }}</label>
    <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}"
        @if ($value !== null) value="{{ $value }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('aria-describedby')->class([
            'mt-1 block rounded-md border border-gray-500 bg-white px-3 py-1.5 text-base text-gray-900 placeholder:text-gray-500 sm:text-sm/6',
            'dark:bg-gray-900 dark:text-gray-100 dark:placeholder:text-gray-400',
            'disabled:bg-gray-100 disabled:text-gray-600 dark:disabled:bg-gray-800 dark:disabled:text-gray-400',
            'read-only:bg-gray-50 dark:read-only:bg-gray-800',
            'aria-[invalid=true]:border-2 aria-[invalid=true]:border-red-600 dark:aria-[invalid=true]:border-red-400',
            'w-full' => $full,
        ]) }}>
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 mb-0 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
    @endif
    @if (filled((string) $help))
        <p id="{{ $id }}-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $help }}</p>
    @endif
</div>
