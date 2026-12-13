@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Log in</h1>

    <x-card class="mt-6">
        <form method="POST" action="{{ route('login') }}" class="space-y-6">
            @csrf

            <x-input name="email" type="email" label="Email address" required autocomplete="email" autofocus />
            <x-input name="password" type="password" label="Password" required autocomplete="current-password" />
            <x-checkbox name="remember" label="Remember me" :checked="(bool) old('remember')" />

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-button type="submit" variant="primary">Log in</x-button>
                @if (Route::has('password.request'))
                    <x-link :href="route('password.request')" class="text-sm">Forgot your password?</x-link>
                @endif
            </div>
        </form>
    </x-card>
</div>
@endsection
