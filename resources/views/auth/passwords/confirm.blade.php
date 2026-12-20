@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Confirm your password</h1>
    {{-- After the h1, as on the other set-up pages (T-075); no wrapper (and no gap) when not forced. --}}
    @if (auth()->user()?->mustSetUpTwoFactor())
        <div class="mt-4">@include('partials.two-factor-required-notice')</div>
    @endif
    <p class="mt-2 mb-0 text-gray-600 dark:text-gray-400">For your security, enter your password to continue. We won't ask again for 15 minutes.</p>

    <x-card class="mt-6">
        <form method="POST" action="{{ route('password.confirm') }}" class="space-y-6">
            @csrf

            {{-- Our own message: the default one doesn't say what to do next. --}}
            <x-input name="password" type="password" label="Password" required autocomplete="current-password" autofocus
                error-text="That password is incorrect. Try again, or use Forgot your password." />

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-button type="submit" variant="primary">Continue</x-button>
                {{-- During forced set-up the profile isn't reachable; Cancel goes back to the choices. --}}
                <x-link :href="auth()->user()->mustSetUpTwoFactor() ? route('profile.two-factor.start') : route('profile.edit')" class="text-sm">Cancel</x-link>
                @if (Route::has('password.request'))
                    <x-link :href="route('password.request')" class="text-sm">Forgot your password?</x-link>
                @endif
            </div>
        </form>
    </x-card>
</div>
@endsection
