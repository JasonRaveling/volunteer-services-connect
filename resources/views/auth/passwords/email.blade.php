@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Forgot password</h1>

    @include('partials.stale-form-notice')

    <x-card class="mt-6">
        {{-- The status message ("If an account exists…") is shown once, by the layout. --}}
        <form method="POST" action="{{ route('password.email') }}" class="space-y-6">
            @csrf

            <x-input name="email" type="email" label="Email address" required autocomplete="email" autofocus
                :aria-describedby="session(\App\Support\StaleFormRedirect::SESSION_KEY) ? 'stale-form-notice' : null" />

            <x-button type="submit" variant="primary">Send password reset link</x-button>
        </form>
    </x-card>
</div>
@endsection
