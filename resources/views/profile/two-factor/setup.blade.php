@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    @include('profile.two-factor._back')
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Set up an authenticator app</h1>
    <div class="tw:mt-4">@include('partials.two-factor-required-notice')</div>

    <x-card class="tw:mt-6">
        <ol class="tw:m-0 tw:list-decimal tw:space-y-8 tw:pl-5 tw:marker:font-semibold">
            <li>
                <strong class="tw:font-semibold">Get an authenticator app.</strong>
                Any app that makes 6-digit sign-in codes works, for example Google Authenticator,
                Microsoft Authenticator, 2FAS or Aegis, or a password manager such as Bitwarden or 1Password.
            </li>

            <li>
                <strong class="tw:font-semibold">Add your account to the app.</strong> Scan this QR code with the app.
                <div class="tw:my-4">
                    {{-- Served from our own URL (not a data: URI) so a strict CSP needs nothing extra.
                         The white padding keeps it scannable in dark mode. --}}
                    <img src="{{ route('profile.two-factor.qr-code') }}" width="200" height="200"
                         class="tw:rounded-md tw:bg-white tw:p-3 tw:ring-1 tw:ring-gray-200"
                         alt="QR code for adding {{ $issuer }} to your authenticator app. If you can't scan it, use the setup key below.">
                </div>
                <p class="tw:m-0">Can't scan it? Enter this setup key in the app instead:</p>
                <p class="tw:mt-1 tw:mb-0">
                    <code id="setup-key" class="tw:select-all tw:break-all tw:rounded tw:bg-gray-100 tw:px-1.5 tw:py-0.5 tw:font-mono tw:text-lg tw:text-gray-900 tw:dark:bg-gray-800 tw:dark:text-gray-100">{{ $setupKey }}</code>
                </p>
                <div class="tw:mt-2 tw:flex tw:flex-wrap tw:items-center tw:gap-2" data-js-only hidden>
                    <x-button size="sm"
                            data-copy-text="{{ str_replace(' ', '', $setupKey) }}"
                            data-copy-done="Setup key copied."
                            data-copy-status="setup-key-status">Copy key</x-button>
                    <span data-copy-visible class="tw:text-sm tw:text-gray-600 tw:dark:text-gray-400"></span>
                </div>
                <div id="setup-key-status" role="status" class="tw:mt-1 tw:text-sm"></div>
                <p class="tw:mt-2 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">Choose "time-based" if the app asks. Account name: {{ $user->email }}.</p>
                <p class="tw:mt-2 tw:mb-0"><x-link :href="$otpauthUrl">Open in an authenticator app on this device</x-link></p>
            </li>

            <li>
                <strong class="tw:font-semibold">Enter the 6-digit code from the app.</strong>
                <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="tw:mt-3 tw:space-y-4">
                    @csrf
                    @include('partials.code-field', [
                        'name' => 'code',
                        'label' => '6-digit code',
                        'hint' => 'The code changes every 30 seconds. Any current code works.',
                        'autocomplete' => 'one-time-code',
                        'inputmode' => 'numeric',
                    ])
                    <x-button type="submit" variant="primary">Turn on two-factor sign-in</x-button>
                </form>
                <form method="POST" action="{{ route('profile.two-factor.cancel') }}" class="tw:mt-2">
                    @csrf
                    <x-button type="submit" variant="link" class="tw:px-0">Cancel</x-button>
                </form>
            </li>
        </ol>
    </x-card>
</div>
@endsection
