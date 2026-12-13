{{-- One labelled code input with hint + error wired for screen readers (T-011 §8).
     Vars: $name, $label, $hint (optional), $autocomplete, $inputmode ('numeric'|'text'). --}}
@php
    $id = $id ?? $name;
    $hasError = $errors->has($name);
    $describedBy = trim((isset($hint) ? $id.'-hint' : '').($hasError ? ' '.$id.'-error' : ''));
@endphp
<div class="mb-3">
    <label for="{{ $id }}" class="form-label">{{ $label }}</label>
    <input type="text" id="{{ $id }}" name="{{ $name }}"
           class="form-control w-auto font-monospace @if ($hasError) is-invalid @endif" size="14"
           inputmode="{{ $inputmode }}" autocomplete="{{ $autocomplete }}"
           autocapitalize="none" spellcheck="false"
           @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
           @if ($hasError) aria-invalid="true" @endif
           @if ($autofocus ?? $hasError) autofocus @endif>
    @isset($hint)
        <div id="{{ $id }}-hint" class="form-text">{{ $hint }}</div>
    @endisset
    @if ($hasError)
        <div id="{{ $id }}-error" class="invalid-feedback">{{ $errors->first($name) }}</div>
    @endif
</div>
