{{-- A button that runs a WebAuthn ceremony in resources/js/security-keys.js, puts the
     result in the hidden "credential" field and submits the surrounding form.
     Vars: $mode ('register'|'assert'), $optionsUrl, $label, $statusId, $messages (array),
     $class (optional), $autofocus (optional). Hidden until the script runs. --}}
@php
    $messages = array_merge([
        'waiting' => 'Waiting for your security key. Insert it and touch it, or follow your browser\'s instructions.',
        'cancelled' => 'The request was cancelled or took too long. Try again when you\'re ready.',
        'duplicate' => 'This key is already added to your account.',
        'error' => 'Something went wrong. Try again.',
        'unsupported' => 'This browser can\'t use security keys. Try a recent version of Chrome, Edge, Firefox or Safari.',
        'insecure' => 'Security keys only work over a secure (https) connection.',
    ], $messages ?? []);
@endphp
<input type="hidden" name="credential" value="" data-webauthn-credential>
<div data-js-only hidden>
    <button type="button" class="btn {{ $class ?? 'btn-primary' }}"
            data-webauthn="{{ $mode }}" data-options-url="{{ $optionsUrl }}" data-status="{{ $statusId }}"
            aria-describedby="{{ $statusId }}"
            @foreach ($messages as $key => $text) data-msg-{{ $key }}="{{ $text }}" @endforeach
            @if ($autofocus ?? false) autofocus @endif>
        <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true" data-webauthn-spinner></span>{{ $label }}
    </button>
</div>
<noscript><p class="mb-0">Security keys need JavaScript turned on.</p></noscript>
<div id="{{ $statusId }}" role="status" class="small mt-2">@error('credential'){{ $message }}@enderror</div>
