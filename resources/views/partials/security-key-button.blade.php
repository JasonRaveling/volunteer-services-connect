{{-- A button that runs a WebAuthn ceremony in resources/js/security-keys.js, puts the
     result in the hidden "credential" field and submits the surrounding form.
     Vars: $mode ('register'|'assert'), $optionsUrl, $label, $statusId, $messages (array),
     $variant (optional: 'primary' (default) or 'secondary'), $autofocus (optional),
     $autostart (optional, assert only: start the ceremony once on page load, T-116).
     Hidden until the script runs. The status region (role="status") exists before any
     message and the button is described by it, so results are announced (T-019).
     data-allowed-origins: the origins the server accepts keys from (config passkeys.allowed_origins).
     Anywhere else (e.g. http://127.0.0.1:8000 when APP_URL is http://localhost:8000) the browser
     refuses the key step, so the script says where to go instead rather than starting a
     ceremony that can only fail (T-077). `wrong_origin` is split at :url into the <template>
     below; the script copies it into the status region and fills in the link (the first allowed
     origin plus the current path), so the address is a real link, built without innerHTML.
     When only the scheme or port differs (same host), "go to" would name an address that looks
     like this one, so `wrong_scheme` / `wrong_port` explain the APP_URL setting instead (T-091).
     The status region wraps long addresses anywhere, so they never scroll sideways at 320px. --}}
@php
    $messages = array_merge([
        'waiting' => 'Waiting for your security key. Insert it and touch it, or follow your browser\'s instructions.',
        'cancelled' => 'The request was cancelled or took too long. Try again when you\'re ready.',
        'duplicate' => 'This key is already added to your account.',
        'error' => 'Something went wrong. Try again.',
        'unsupported' => 'This browser can\'t use security keys. Try a recent version of Chrome, Edge, Firefox or Safari.',
        'insecure' => 'Security keys only work over a secure (https) connection.',
        'wrong_origin' => 'Security keys don\'t work at this address. Go to :url and try there (you may need to sign in again).',
        // Same host, other scheme or port than the accepted origin (T-091). Filled in by the
        // script: :configured / :current (origins), :configured_scheme / :current_scheme,
        // :configured_port / :current_port.
        'wrong_scheme' => 'Security keys can\'t be used here because the site\'s address setting doesn\'t match this page: it\'s set to :configured, but this page is :current (:current_scheme instead of :configured_scheme). Ask an administrator to set APP_URL to :current.',
        'wrong_port' => 'Security keys can\'t be used here because the site\'s address setting doesn\'t match this page: it\'s set to :configured, but this page is :current (port :current_port instead of :configured_port). Ask an administrator to set APP_URL to :current.',
        'misconfigured' => 'Security keys can\'t be used at this address because the site\'s address settings don\'t match it. Ask an administrator to check APP_URL (and WEBAUTHN_ID, if set).',
    ], $messages ?? []);
    $allowedOrigins = array_values((array) config('passkeys.allowed_origins', []));
    [$wrongOriginBefore, $wrongOriginAfter] = array_pad(explode(':url', $messages['wrong_origin'], 2), 2, '');
@endphp
<input type="hidden" name="credential" value="" data-webauthn-credential>
<div data-js-only hidden>
    <x-button :variant="$variant ?? 'primary'"
        data-webauthn="{{ $mode }}" data-options-url="{{ $optionsUrl }}" data-status="{{ $statusId }}"
        aria-describedby="{{ $statusId }}" :autofocus="$autofocus ?? false" :data-webauthn-autostart="($autostart ?? false) ? 'once' : null"
        :data-msg-waiting="$messages['waiting']" :data-msg-cancelled="$messages['cancelled']"
        :data-msg-duplicate="$messages['duplicate']" :data-msg-error="$messages['error']"
        :data-msg-unsupported="$messages['unsupported']" :data-msg-insecure="$messages['insecure']"
        :data-msg-misconfigured="$messages['misconfigured']"
        :data-msg-wrong-scheme="$messages['wrong_scheme']" :data-msg-wrong-port="$messages['wrong_port']"
        :data-allowed-origins="json_encode($allowedOrigins, JSON_UNESCAPED_SLASHES)">
        <span class="inline-block size-4 animate-spin rounded-full border-2 border-current border-r-transparent motion-reduce:animate-none" aria-hidden="true" data-webauthn-spinner hidden></span>{{ $label }}
    </x-button>
</div>
<noscript><p class="m-0">Security keys need JavaScript turned on.</p></noscript>
<template id="{{ $statusId }}-wrong-origin">{{ $wrongOriginBefore }}<x-link href="#" class="[overflow-wrap:anywhere]" data-webauthn-origin-link></x-link>{{ $wrongOriginAfter }}</template>
<div id="{{ $statusId }}" role="status" class="mt-2 text-sm [overflow-wrap:anywhere]">@error('credential'){{ $message }}@enderror</div>
