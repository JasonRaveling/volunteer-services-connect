@extends('layouts.app')

@section('content')
<div class="container">
    <p class="mb-2"><a href="{{ route('profile.edit') }}"><x-icon name="back" class="me-1" />Back to profile</a></p>
    <h1 class="h3 mb-3">Set up an authenticator app</h1>
    @include('partials.two-factor-required-notice')

    <div class="card">
        <div class="card-body">
            <ol class="mb-0 ps-3">
                <li class="mb-4">
                    <strong>Get an authenticator app.</strong>
                    Any app that makes 6-digit sign-in codes works, for example Google Authenticator,
                    Microsoft Authenticator, 2FAS or Aegis, or a password manager such as Bitwarden or 1Password.
                </li>

                <li class="mb-4">
                    <strong>Add your account to the app.</strong> Scan this QR code with the app.
                    <div class="my-3">
                        {{-- Served from our own URL (not a data: URI) so a strict CSP needs nothing extra.
                             The white padding keeps it scannable in dark mode. --}}
                        <img src="{{ route('profile.two-factor.qr-code') }}" width="200" height="200"
                             class="bg-white p-3 border rounded"
                             alt="QR code for adding {{ $issuer }} to your authenticator app. If you can't scan it, use the setup key below.">
                    </div>
                    <p class="mb-1">Can't scan it? Enter this setup key in the app instead:</p>
                    <p class="mb-1">
                        <code id="setup-key" class="fs-5 user-select-all text-break text-body">{{ $setupKey }}</code>
                    </p>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2" data-js-only hidden>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-copy-text="{{ str_replace(' ', '', $setupKey) }}"
                                data-copy-done="Setup key copied."
                                data-copy-status="setup-key-status">Copy key</button>
                        <span data-copy-visible class="small text-body-secondary"></span>
                    </div>
                    <div id="setup-key-status" role="status" class="small mb-2"></div>
                    <p class="mb-1 text-body-secondary">Choose "time-based" if the app asks. Account name: {{ $user->email }}.</p>
                    <p class="mb-0"><a href="{{ $otpauthUrl }}">Open in an authenticator app on this device</a></p>
                </li>

                <li>
                    <strong>Enter the 6-digit code from the app.</strong>
                    <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="mt-2">
                        @csrf
                        @include('partials.code-field', [
                            'name' => 'code',
                            'label' => '6-digit code',
                            'hint' => 'The code changes every 30 seconds. Any current code works.',
                            'autocomplete' => 'one-time-code',
                            'inputmode' => 'numeric',
                        ])
                        <button type="submit" class="btn btn-primary">Turn on two-factor sign-in</button>
                    </form>
                    <form method="POST" action="{{ route('profile.two-factor.cancel') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-link px-0">Cancel</button>
                    </form>
                </li>
            </ol>
        </div>
    </div>
</div>
@endsection
