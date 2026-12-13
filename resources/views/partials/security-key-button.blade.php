{{-- A button that runs a WebAuthn ceremony in resources/js/security-keys.js, puts the
     result in the hidden "credential" field and submits the surrounding form.
     Vars: $mode ('register'|'assert'), $optionsUrl, $label, $statusId, $messages (array),
     $variant (optional: 'primary' (default) or 'secondary'), $autofocus (optional).
     Hidden until the script runs. The status region (role="status") exists before any
     message and the button is described by it, so results are announced (T-019). --}}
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
    <x-button :variant="$variant ?? 'primary'"
        data-webauthn="{{ $mode }}" data-options-url="{{ $optionsUrl }}" data-status="{{ $statusId }}"
        aria-describedby="{{ $statusId }}" :autofocus="$autofocus ?? false"
        :data-msg-waiting="$messages['waiting']" :data-msg-cancelled="$messages['cancelled']"
        :data-msg-duplicate="$messages['duplicate']" :data-msg-error="$messages['error']"
        :data-msg-unsupported="$messages['unsupported']" :data-msg-insecure="$messages['insecure']">
        <span class="tw:inline-block tw:size-4 tw:animate-spin tw:rounded-full tw:border-2 tw:border-current tw:border-r-transparent tw:motion-reduce:animate-none" aria-hidden="true" data-webauthn-spinner hidden></span>{{ $label }}
    </x-button>
</div>
<noscript><p class="tw:m-0">Security keys need JavaScript turned on.</p></noscript>
<div id="{{ $statusId }}" role="status" class="tw:mt-2 tw:text-sm">@error('credential'){{ $message }}@enderror</div>
