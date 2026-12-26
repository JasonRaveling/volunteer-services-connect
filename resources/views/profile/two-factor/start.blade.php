@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Set up two-factor sign-in</h1>
    {{-- After the h1, as on the other set-up pages (T-075); no wrapper (and no gap) when not forced. --}}
    @if (auth()->user()->mustSetUpTwoFactor())
        <div class="mt-4">@include('partials.two-factor-required-notice')</div>
    @endif

    <p class="mt-2 mb-0 text-gray-600 dark:text-gray-400">Choose how you'll confirm it's you when you sign in. You can add the other way later from your profile.</p>

    <ul class="mt-6 mb-0 list-none space-y-4 p-0" role="list" aria-label="Ways to set up two-factor sign-in">
        <li class="flex items-start gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
            <x-icon name="authenticator-app" class="size-6 shrink-0 text-indigo-600 dark:text-indigo-400" />
            <div class="min-w-0">
                <x-link :href="route('profile.two-factor.setup')" class="font-semibold">Use an authenticator app</x-link>
                <p class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">Get a 6-digit code from an app on your phone or your password manager.</p>
            </div>
        </li>
        {{-- Shown by resources/js/security-keys.js only where security keys can work (https or localhost, supported browser). --}}
        <li class="flex items-start gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800" data-webauthn-option hidden>
            <x-icon name="security-key" class="size-6 shrink-0 text-indigo-600 dark:text-indigo-400" />
            <div class="min-w-0">
                <x-link :href="route('profile.two-factor.keys.create')" class="font-semibold">Use a security key or passkey</x-link>
                <p class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey on your phone, computer or password manager.</p>
            </div>
        </li>
    </ul>
    {{-- Hidden by security-keys.js where keys can work, so it only explains a missing option. --}}
    <p class="mt-4 mb-0 text-sm text-gray-600 dark:text-gray-400" data-webauthn-unavailable>
        Security keys and passkeys aren't offered here because this browser or connection can't use them (they need a secure https connection and a recent browser).
    </p>
    {{-- Shown by security-keys.js instead of the key option when this page's address isn't one
         the server accepts keys from (e.g. 127.0.0.1 while APP_URL is localhost) (T-077). When only
         the scheme or port differs, the script swaps in data-msg-wrong-scheme|port (T-091). --}}
    @php
        $keyOrigins = array_values((array) config('passkeys.allowed_origins', []));
        $keyChooserUrl = $keyOrigins ? $keyOrigins[0].parse_url(route('profile.two-factor.start'), PHP_URL_PATH) : null;
    @endphp
    @if ($keyChooserUrl)
        <p class="mt-4 mb-0 text-sm text-gray-600 [overflow-wrap:anywhere] dark:text-gray-400" data-webauthn-wrong-origin-note data-allowed-origins="{{ json_encode($keyOrigins, JSON_UNESCAPED_SLASHES) }}"
            data-msg-wrong-scheme="Security keys and passkeys aren't offered here because the site's address setting doesn't match this page: it's set to :configured, but this page is :current (:current_scheme instead of :configured_scheme). Ask an administrator to set APP_URL to :current."
            data-msg-wrong-port="Security keys and passkeys aren't offered here because the site's address setting doesn't match this page: it's set to :configured, but this page is :current (port :current_port instead of :configured_port). Ask an administrator to set APP_URL to :current."
            hidden>
            Security keys and passkeys aren't offered at this address. To use one, go to <x-link :href="$keyChooserUrl" class="[overflow-wrap:anywhere]">{{ $keyChooserUrl }}</x-link> (you may need to sign in again).
        </p>
    @endif

    @unless (auth()->user()->mustSetUpTwoFactor())
        <p class="mt-6 mb-0"><x-link :href="route('profile.edit')">Back to profile</x-link></p>
    @endunless
</div>
@endsection
