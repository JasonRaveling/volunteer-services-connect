@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    @include('profile.two-factor._back')
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Add a security key</h1>
    <div class="tw:mt-4">@include('partials.two-factor-required-notice')</div>

    <x-card class="tw:mt-6">
        <p class="tw:m-0">Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey saved on your phone, computer or password manager.</p>

        <form method="POST" action="{{ route('profile.two-factor.keys.store') }}" class="tw:mt-4 tw:space-y-4">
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
            <p class="tw:mt-4 tw:mb-0 tw:text-sm"><x-link :href="route('profile.edit')">Cancel</x-link></p>
        @endunless
    </x-card>
</div>
@endsection
