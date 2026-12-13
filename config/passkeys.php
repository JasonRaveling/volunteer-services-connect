<?php

// laravel/passkeys (T-026). Used only through App\Support\SecurityKeys as a SECOND
// factor; the package's own routes (passkey login, confirm, management) are turned
// off in AppServiceProvider, so guard/middleware/throttle/redirect don't apply.

$appOrigin = (function (?string $url): ?string {
    $parts = parse_url((string) $url);
    if (! isset($parts['scheme'], $parts['host'])) {
        return null;
    }

    return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
})(config('app.url'));

return [
    // Keys only work on this domain: the host of APP_URL unless WEBAUTHN_ID says otherwise
    // (DEPLOYMENT.md §9). Browsers need https, or http://localhost (not 127.0.0.1).
    'relying_party_id' => env('WEBAUTHN_ID') ?: parse_url((string) config('app.url'), PHP_URL_HOST),

    // The APP_URL origin, plus any extra comma-separated WEBAUTHN_ORIGINS.
    'allowed_origins' => array_values(array_filter([
        $appOrigin,
        ...array_map('trim', explode(',', (string) env('WEBAUTHN_ORIGINS', ''))),
    ])),

    // Derives the opaque user handle sent to authenticators. Stored per key, so
    // rotating APP_KEY doesn't break existing keys.
    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),

    // T-011: 5 minutes to find and touch the key.
    'timeout' => 300000,

    // Unused (package routes are off), kept so the package's defaults stay explicit.
    'guard' => 'web',
    'middleware' => ['web'],
    'management_middleware' => ['password.confirm'],
    'throttle' => 'throttle:6,1',
    'redirect' => '/',
];
