@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    @include('partials.two-factor-required-notice')

    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Confirm your password</h1>
    <p class="tw:mt-2 tw:mb-0 tw:text-gray-600 tw:dark:text-gray-400">For your security, enter your password to continue. We won't ask again for 15 minutes.</p>

    <x-card class="tw:mt-6">
        <form method="POST" action="{{ route('password.confirm') }}" class="tw:space-y-6">
            @csrf

            {{-- Our own message: the default one doesn't say what to do next. --}}
            <x-input name="password" type="password" label="Password" required autocomplete="current-password" autofocus
                error-text="That password is incorrect. Try again, or use Forgot your password." />

            <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                <x-button type="submit" variant="primary">Continue</x-button>
                {{-- During forced set-up the profile isn't reachable; Cancel goes back to the choices. --}}
                <x-link :href="auth()->user()->mustSetUpTwoFactor() ? route('profile.two-factor.start') : route('profile.edit')" class="tw:text-sm">Cancel</x-link>
                @if (Route::has('password.request'))
                    <x-link :href="route('password.request')" class="tw:text-sm">Forgot your password?</x-link>
                @endif
            </div>
        </form>
    </x-card>
</div>
@endsection
