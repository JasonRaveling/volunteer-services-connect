@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Reset two-factor sign-in for {{ $user->name }}</h1>

    <x-card class="tw:mt-6">
        <div class="tw:space-y-4">
            <p>
                Their authenticator app, security keys and recovery codes will be removed and they'll be
                signed out everywhere. They can then sign in with just their password and set it up again.
            </p>
            <p>Only do this if you're sure the request really comes from {{ $user->name }}: for example, check with them in person or by phone.</p>

            <form method="POST" action="{{ route('users.two-factor.destroy', $user) }}" class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="danger">Reset two-factor sign-in</x-button>
                <x-link :href="route('users.edit', $user)" class="tw:text-sm">Cancel</x-link>
            </form>
        </div>
    </x-card>
</div>
@endsection
