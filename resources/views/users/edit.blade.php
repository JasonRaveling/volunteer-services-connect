@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <h1 class="mt-0 mb-6 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Edit user</h1>
    <form method="POST" action="{{ route('users.update', $user) }}" class="m-0">
        @csrf
        @method('PUT')
        @include('users._form')
    </form>

    {{-- Separate from the user form (T-011 §6.3). --}}
    <section aria-labelledby="user-tfa-heading" class="mt-10 border-t border-gray-200 pt-6 dark:border-gray-800">
        <h2 id="user-tfa-heading" class="mt-0 mb-2 text-lg font-semibold text-gray-900 dark:text-gray-100">Two-factor sign-in</h2>
        @if ($user->is(auth()->user()))
            <p class="m-0 text-base/7">Manage your own two-factor sign-in on your <x-link :href="route('profile.edit').'#tfa-heading'">profile</x-link>.</p>
        @elseif ($user->hasTwoFactorEnabled())
            @php
                $codesLeft = $user->unusedRecoveryCodeCount();
                $keyCount = $user->passkeys()->count();
                $methods = array_filter([
                    $user->hasAuthenticatorApp() ? 'authenticator app' : null,
                    $keyCount ? $keyCount.' '.Str::plural('security key', $keyCount) : null,
                ]);
                $since = $user->twoFactorEnabledSince()?->copy()->tz(\App\Models\Setting::get('timezone', config('ivs.default_settings.timezone')));
            @endphp
            <p class="mt-0 mb-4 text-base/7">
                On{{ $since ? ' since '.$since->format('j M Y') : '' }}.
                Methods: {{ implode(', ', $methods) }}.
                {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left.
            </p>
            <x-button variant="danger-secondary" :href="route('users.two-factor.reset', $user)">Reset two-factor sign-in</x-button>
        @else
            <p class="m-0 text-base/7">Off.</p>
        @endif
    </section>
</div>
@endsection
