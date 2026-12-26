@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Choose a new password</h1>

    @include('partials.stale-form-notice')

    <x-card class="mt-6">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-6">
            @csrf

            <input type="hidden" name="token" value="{{ $token }}">

            <x-input name="email" type="email" label="Email address" :value="$email ?? null" required autocomplete="email" autofocus
                :aria-describedby="session(\App\Support\StaleFormRedirect::SESSION_KEY) ? 'stale-form-notice' : null" />
            <x-input name="password" type="password" label="New password" required autocomplete="new-password" />
            <x-input name="password_confirmation" id="password-confirm" type="password" label="Confirm new password" required autocomplete="new-password" />

            <x-button type="submit" variant="primary">Reset password</x-button>
        </form>
    </x-card>
</div>
@endsection
