@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-md tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Choose a new password</h1>

    <x-card class="tw:mt-6">
        <form method="POST" action="{{ route('password.update') }}" class="tw:space-y-6">
            @csrf

            <input type="hidden" name="token" value="{{ $token }}">

            <x-input name="email" type="email" label="Email address" :value="$email ?? null" required autocomplete="email" autofocus />
            <x-input name="password" type="password" label="New password" required autocomplete="new-password" />
            <x-input name="password_confirmation" id="password-confirm" type="password" label="Confirm new password" required autocomplete="new-password" />

            <x-button type="submit" variant="primary">Reset password</x-button>
        </form>
    </x-card>
</div>
@endsection
