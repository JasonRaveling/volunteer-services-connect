@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Rename security key</h1>

    <x-card class="mt-6">
        <form method="POST" action="{{ route('profile.two-factor.keys.update', $key->id) }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <x-input name="name" label="Name for this key" :value="$key->name" maxlength="{{ \App\Support\SecurityKeys::NAME_MAX }}" autocomplete="off" autofocus
                help="So you can tell your keys apart, for example 'Blue YubiKey' or 'Work laptop'." />
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-button type="submit" variant="primary">Save</x-button>
                <x-link :href="route('profile.edit')" class="text-sm">Cancel</x-link>
            </div>
        </form>
    </x-card>
</div>
@endsection
