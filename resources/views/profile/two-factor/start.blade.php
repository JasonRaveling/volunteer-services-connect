@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    @include('partials.two-factor-required-notice')
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Set up two-factor sign-in</h1>

    <p class="tw:mt-2 tw:mb-0 tw:text-gray-600 tw:dark:text-gray-400">Choose how you'll confirm it's you when you sign in. You can add the other way later from your profile.</p>

    <ul class="tw:mt-6 tw:mb-0 tw:list-none tw:space-y-4 tw:p-0" role="list" aria-label="Ways to set up two-factor sign-in">
        <li class="tw:rounded-lg tw:bg-white tw:p-4 tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800">
            <x-link :href="route('profile.two-factor.setup')" class="tw:font-semibold">Use an authenticator app</x-link>
            <p class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">Get a 6-digit code from an app on your phone or your password manager.</p>
        </li>
        {{-- Shown by resources/js/security-keys.js only where security keys can work (https or localhost, supported browser). --}}
        <li class="tw:rounded-lg tw:bg-white tw:p-4 tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800" data-webauthn-option hidden>
            <x-link :href="route('profile.two-factor.keys.create')" class="tw:font-semibold">Use a security key or passkey</x-link>
            <p class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey on your phone, computer or password manager.</p>
        </li>
    </ul>
    {{-- Hidden by security-keys.js where keys can work, so it only explains a missing option. --}}
    <p class="tw:mt-4 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400" data-webauthn-unavailable>
        Security keys and passkeys aren't offered here because this browser or connection can't use them (they need a secure https connection and a recent browser).
    </p>

    @unless (auth()->user()->mustSetUpTwoFactor())
        <p class="tw:mt-6 tw:mb-0"><x-link :href="route('profile.edit')">Back to profile</x-link></p>
    @endunless
</div>
@endsection
