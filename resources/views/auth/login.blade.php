@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-md tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Log in</h1>

    <x-card class="tw:mt-6">
        <form method="POST" action="{{ route('login') }}" class="tw:space-y-6">
            @csrf

            <x-input name="email" type="email" label="Email address" required autocomplete="email" autofocus />
            <x-input name="password" type="password" label="Password" required autocomplete="current-password" />
            <x-checkbox name="remember" label="Remember me" :checked="(bool) old('remember')" />

            <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                <x-button type="submit" variant="primary">Log in</x-button>
                @if (Route::has('password.request'))
                    <x-link :href="route('password.request')" class="tw:text-sm">Forgot your password?</x-link>
                @endif
            </div>
        </form>
    </x-card>
</div>
@endsection
