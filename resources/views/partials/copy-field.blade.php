{{-- An outlined, content-sized field (label + value) with a same-height icon-only copy
     button. Vars: $label, $value (display text), $copy (text to copy; default $value),
     $ariaLabel (button aria-label), $disabled (disable the copy button; default false). --}}
@php
    $copy = $copy ?? $value;
    $disabled = $disabled ?? false;
@endphp

<div class="input-group w-auto mw-100 mb-2">
    <span class="input-group-text">{{ $label }}</span>
    <input type="text" class="form-control flex-grow-0 bg-body-tertiary" style="width: auto"
        size="{{ min(max(mb_strlen($value) + 2, 6), 60) }}" value="{{ $value }}" readonly aria-label="{{ $label }}">
    <button type="button" class="btn btn-outline-secondary btn-icon" data-copy-text="{{ $copy }}"
        aria-label="{{ $ariaLabel ?? 'Copy '.\Illuminate\Support\Str::lower($label) }}" @disabled($disabled)>
        <x-icon name="copy" />
    </button>
</div>
