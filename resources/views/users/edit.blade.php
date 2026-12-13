@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Edit user</h1>
    <form method="POST" action="{{ route('users.update', $user) }}">
        @csrf
        @method('PUT')
        @include('users._form')
    </form>

    {{-- Separate from the user form (T-011 §6.3). --}}
    <section aria-labelledby="user-tfa-heading" class="mt-4">
        <h2 id="user-tfa-heading" class="h5">Two-factor sign-in</h2>
        @if ($user->is(auth()->user()))
            <p>Manage your own two-factor sign-in on your <a href="{{ route('profile.edit') }}#tfa-heading">profile</a>.</p>
        @elseif ($user->hasTwoFactorEnabled())
            @php
                $codesLeft = $user->unusedRecoveryCodeCount();
                $keyCount = $user->webAuthnCredentials()->whereNull('disabled_at')->count();
                $methods = array_filter([
                    $user->hasAuthenticatorApp() ? 'authenticator app' : null,
                    $keyCount ? $keyCount.' '.Str::plural('security key', $keyCount) : null,
                ]);
                $since = $user->twoFactorEnabledSince()?->copy()->tz(\App\Models\Setting::get('timezone', config('ivs.default_settings.timezone')));
            @endphp
            <p>
                On{{ $since ? ' since '.$since->format('j M Y') : '' }}.
                Methods: {{ implode(', ', $methods) }}.
                {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left.
            </p>
            <a href="{{ route('users.two-factor.reset', $user) }}" class="btn btn-outline-danger">Reset two-factor sign-in</a>
        @else
            <p>Off.</p>
        @endif
    </section>
</div>
@endsection
