{{-- One labelled code input with hint + error wired for screen readers (T-011 §8), built
     on <x-input> (error first in aria-describedby, then the hint).
     Vars: $name, $label, $hint (optional), $autocomplete, $inputmode ('numeric'|'text'),
     $autofocus (optional; defaults to "when there's an error"). --}}
@php
    $hasError = $errors->has($name);
@endphp
<x-input :name="$name" :id="$id ?? $name" :label="$label" :help="$hint ?? null" :full="false"
    size="14" class="tw:font-mono"
    :inputmode="$inputmode" :autocomplete="$autocomplete"
    autocapitalize="none" spellcheck="false"
    :autofocus="$autofocus ?? $hasError" />
