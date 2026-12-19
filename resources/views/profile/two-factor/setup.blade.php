@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    @include('profile.two-factor._back')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Set up an authenticator app</h1>
    <div class="mt-4">@include('partials.two-factor-required-notice')</div>

    <x-card class="mt-6">
        <ol class="m-0 list-decimal space-y-8 pl-5 marker:font-semibold">
            <li>
                <strong class="font-semibold">Get an authenticator app.</strong>
                Any app that makes 6-digit sign-in codes works, for example Google Authenticator,
                Microsoft Authenticator, 2FAS or Aegis, or a password manager such as Bitwarden or 1Password.
            </li>

            <li>
                <strong class="font-semibold">Add your account to the app.</strong> Scan this QR code with the app.
                <div class="my-4">
                    {{-- Served from our own URL (not a data: URI) so a strict CSP needs nothing extra.
                         The white padding keeps it scannable in dark mode. --}}
                    <img src="{{ route('profile.two-factor.qr-code') }}" width="200" height="200"
                         class="rounded-md bg-white p-3 ring-1 ring-gray-200"
                         alt="QR code for adding {{ $issuer }} to your authenticator app. If you can't scan it, use the setup key below.">
                </div>
                <p class="m-0">Can't scan it? Enter this setup key in the app instead:</p>
                <p class="mt-1 mb-0">
                    <code id="setup-key" class="select-all break-all rounded bg-gray-100 px-1.5 py-0.5 font-mono text-lg text-gray-900 dark:bg-gray-800 dark:text-gray-100">{{ $setupKey }}</code>
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-2" data-js-only hidden>
                    <x-button size="sm"
                            data-copy-text="{{ str_replace(' ', '', $setupKey) }}"
                            data-copy-done="Setup key copied."
                            data-copy-status="setup-key-status">Copy key</x-button>
                    <span data-copy-visible class="text-sm text-gray-600 dark:text-gray-400"></span>
                </div>
                <div id="setup-key-status" role="status" class="mt-1 text-sm"></div>
                <p class="mt-2 mb-0 text-sm text-gray-600 dark:text-gray-400">Choose "time-based" if the app asks. Account name: {{ $user->email }}.</p>
                <p class="mt-2 mb-0"><x-link :href="$otpauthUrl">Open in an authenticator app on this device</x-link></p>
            </li>

            <li>
                <strong class="font-semibold">Enter the 6-digit code from the app.</strong>
                <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="mt-3 space-y-4">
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
                <form method="POST" action="{{ route('profile.two-factor.cancel') }}" class="mt-2">
                    @csrf
                    <x-button type="submit" variant="link" class="px-0">Cancel</x-button>
                </form>
            </li>
        </ol>
    </x-card>
</div>
@endsection
