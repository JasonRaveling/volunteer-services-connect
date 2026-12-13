@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Rename security key</h1>

    <x-card class="tw:mt-6">
        <form method="POST" action="{{ route('profile.two-factor.keys.update', $key->id) }}" class="tw:space-y-4">
            @csrf
            @method('PATCH')
            <x-input name="name" label="Name for this key" :value="$key->name" maxlength="{{ \App\Support\SecurityKeys::NAME_MAX }}" autocomplete="off" autofocus
                help="So you can tell your keys apart, for example 'Blue YubiKey' or 'Work laptop'." />
            <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                <x-button type="submit" variant="primary">Save</x-button>
                <x-link :href="route('profile.edit')" class="tw:text-sm">Cancel</x-link>
            </div>
        </form>
    </x-card>
</div>
@endsection
