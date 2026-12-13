@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-md tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Forgot password</h1>

    <x-card class="tw:mt-6">
        {{-- The status message ("If an account exists…") is shown once, by the layout. --}}
        <form method="POST" action="{{ route('password.email') }}" class="tw:space-y-6">
            @csrf

            <x-input name="email" type="email" label="Email address" required autocomplete="email" autofocus />

            <x-button type="submit" variant="primary">Send password reset link</x-button>
        </form>
    </x-card>
</div>
@endsection
