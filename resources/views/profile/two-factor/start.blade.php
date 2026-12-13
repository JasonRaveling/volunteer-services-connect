@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.two-factor-required-notice')
    <h1 class="h3 mb-3">Set up two-factor sign-in</h1>

    <p>Choose how you'll confirm it's you when you sign in. You can add the other way later from your profile.</p>

    <ul class="list-unstyled" role="list" aria-label="Ways to set up two-factor sign-in">
        <li class="mb-3">
            <a href="{{ route('profile.two-factor.setup') }}" class="fw-semibold">Use an authenticator app</a>
            <p class="mb-0 text-body-secondary">Get a 6-digit code from an app on your phone or your password manager.</p>
        </li>
        {{-- Shown by resources/js/security-keys.js only where security keys can work (https or localhost, supported browser). --}}
        <li class="mb-3" data-webauthn-option hidden>
            <a href="{{ route('profile.two-factor.keys.create') }}" class="fw-semibold">Use a security key or passkey</a>
            <p class="mb-0 text-body-secondary">Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey on your phone, computer or password manager.</p>
        </li>
    </ul>

    @unless (auth()->user()->mustUseTwoFactor())
        <p><a href="{{ route('profile.edit') }}">Back to profile</a></p>
    @endunless
</div>
@endsection
