@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:mt-0 tw:mb-6 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Edit user</h1>
    <form method="POST" action="{{ route('users.update', $user) }}" class="tw:m-0">
        @csrf
        @method('PUT')
        @include('users._form')
    </form>

    {{-- Separate from the user form (T-011 §6.3). --}}
    <section aria-labelledby="user-tfa-heading" class="tw:mt-10 tw:border-t tw:border-gray-200 tw:pt-6 tw:dark:border-gray-800">
        <h2 id="user-tfa-heading" class="tw:mt-0 tw:mb-2 tw:text-lg tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Two-factor sign-in</h2>
        @if ($user->is(auth()->user()))
            <p class="tw:m-0 tw:text-base/7">Manage your own two-factor sign-in on your <x-link :href="route('profile.edit').'#tfa-heading'">profile</x-link>.</p>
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
            <p class="tw:mt-0 tw:mb-4 tw:text-base/7">
                On{{ $since ? ' since '.$since->format('j M Y') : '' }}.
                Methods: {{ implode(', ', $methods) }}.
                {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left.
            </p>
            <x-button variant="danger-secondary" :href="route('users.two-factor.reset', $user)">Reset two-factor sign-in</x-button>
        @else
            <p class="tw:m-0 tw:text-base/7">Off.</p>
        @endif
    </section>
</div>
@endsection
