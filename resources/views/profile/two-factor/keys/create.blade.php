@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    @include('profile.two-factor._back')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Add a security key</h1>
    <div class="mt-4">@include('partials.two-factor-required-notice')</div>

    <x-card class="mt-6">
        <p class="m-0">Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey saved on your phone, computer or password manager.</p>

        <form method="POST" action="{{ route('profile.two-factor.keys.store') }}" class="mt-4 space-y-4">
            @csrf
            <div data-webauthn-needs-support>
                <x-input name="name" label="Name for this key" maxlength="{{ \App\Support\SecurityKeys::NAME_MAX }}" autocomplete="off"
                    help="So you can tell your keys apart, for example 'Blue YubiKey' or 'Work laptop'."
                    :autofocus="$errors->has('name')" />
            </div>

            @include('partials.security-key-button', [
                'mode' => 'register',
                'optionsUrl' => route('profile.two-factor.keys.options'),
                'label' => 'Add key',
                'statusId' => 'key-status',
                'autofocus' => $errors->has('credential'),
                'messages' => [
                    'cancelled' => 'The key wasn\'t added. The request was cancelled or took too long. Try again when you\'re ready.',
                    'error' => 'Something went wrong saving the key. Try again.',
                ],
            ])
        </form>
        @unless (auth()->user()->mustSetUpTwoFactor())
            <p class="mt-4 mb-0 text-sm"><x-link :href="route('profile.edit')">Cancel</x-link></p>
        @endunless
    </x-card>
</div>
@endsection
