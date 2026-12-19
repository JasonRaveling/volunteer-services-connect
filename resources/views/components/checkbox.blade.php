{{-- Checkbox or radio with its label as one click target, ≥ 24px tall (T-033 Part 3 #4,
     T-048 §4.9). Native control with accent-color; the UA draws its border.
     <x-checkbox name="departments[]" :value="$d->id" :id="'dept-'.$d->id" :label="$d->name" :checked="…" />
     type="radio" for radios; group them in a <fieldset> with a <legend>.
     Error wiring is for single checkboxes (e.g. "remember"); a group shows its error once,
     after the legend, with the group's own id. --}}
@props(['name', 'label', 'value' => '1', 'id' => null, 'checked' => false, 'help' => null, 'type' => 'checkbox'])

@php
    $key = \App\View\FormField::key($name);
    $id ??= \App\View\FormField::id($name);
    $single = ! str_ends_with($name, '[]') && $type === 'checkbox';
    $error = $single ? \App\View\FormField::error($errors ?? null, $key) : null;
    $describedBy = \App\View\FormField::describedBy($id, $error, $help, $attributes->get('aria-describedby'));
@endphp

<div class="flex items-start gap-3">
    <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @checked($checked)
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('aria-describedby')->class('mt-1 size-4 shrink-0 cursor-pointer accent-indigo-600 dark:accent-indigo-500 disabled:cursor-not-allowed') }}>
    <div class="text-sm/6">
        <label for="{{ $id }}" class="cursor-pointer text-gray-900 dark:text-gray-100">{{ $label }}</label>
        @if ($error)
            <p id="{{ $id }}-error" class="mb-0 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
        @endif
        @if (filled((string) $help))
            <p id="{{ $id }}-help" class="mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $help }}</p>
        @endif
    </div>
</div>
