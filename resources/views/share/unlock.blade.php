@extends('layouts.public')

@section('title', 'Enter passphrase')

@section('content')
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900">Enter passphrase</h1>
    <p class="tw:mt-1 tw:mb-6 tw:text-base/7 tw:text-gray-600">This shared page is protected.</p>

    <form method="POST" action="{{ route('share.unlock', $token) }}" class="tw:m-0 tw:max-w-sm tw:space-y-4">
        @csrf
        <x-input type="password" name="passphrase" label="Passphrase" autofocus required autocomplete="off" />
        <x-button variant="primary" type="submit">View</x-button>
    </form>
@endsection
