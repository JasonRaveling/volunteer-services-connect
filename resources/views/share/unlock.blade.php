@extends('layouts.public')

@section('title', 'Enter passphrase')

@section('content')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Enter passphrase</h1>
    <p class="mt-1 mb-6 text-base/7 text-gray-600 dark:text-gray-400">This shared page is protected.</p>

    <form method="POST" action="{{ route('share.unlock', $token) }}" class="m-0 max-w-sm space-y-4">
        @csrf
        <x-input type="password" name="passphrase" label="Passphrase" autofocus required autocomplete="off" />
        <x-button variant="primary" type="submit">View</x-button>
    </form>
@endsection
