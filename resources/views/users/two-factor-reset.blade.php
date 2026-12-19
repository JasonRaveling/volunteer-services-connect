@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Reset two-factor sign-in for {{ $user->name }}</h1>

    <x-card class="mt-6">
        <div class="space-y-4">
            <p>
                Their authenticator app, security keys and recovery codes will be removed and they'll be
                signed out everywhere. They can then sign in with just their password and set it up again.
            </p>
            <p>Only do this if you're sure the request really comes from {{ $user->name }}: for example, check with them in person or by phone.</p>

            <form method="POST" action="{{ route('users.two-factor.destroy', $user) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="danger">Reset two-factor sign-in</x-button>
                <x-link :href="route('users.edit', $user)" class="text-sm">Cancel</x-link>
            </form>
        </div>
    </x-card>
</div>
@endsection
