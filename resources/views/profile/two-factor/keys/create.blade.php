@extends('layouts.app')

@section('content')
<div class="container">
    <p class="mb-2"><a href="{{ route('profile.edit') }}"><x-icon name="back" class="me-1" />Back to profile</a></p>
    <h1 class="h3 mb-3">Add a security key</h1>
    @include('partials.two-factor-required-notice')

    <div class="card">
        <div class="card-body">
            <p>Use a USB, NFC or Bluetooth security key (such as a YubiKey), or a passkey saved on your phone, computer or password manager.</p>

            <form method="POST" action="{{ route('profile.two-factor.keys.store') }}">
                @csrf
                @php $nameError = $errors->has('name'); @endphp
                <div class="mb-3" data-webauthn-needs-support>
                    <label for="name" class="form-label">Name for this key</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="{{ \App\Support\SecurityKeys::NAME_MAX }}"
                           autocomplete="off" class="form-control @if ($nameError) is-invalid @endif"
                           aria-describedby="name-hint{{ $nameError ? ' name-error' : '' }}" @if ($nameError) aria-invalid="true" autofocus @endif>
                    <div id="name-hint" class="form-text">So you can tell your keys apart, for example 'Blue YubiKey' or 'Work laptop'.</div>
                    @error('name')<div id="name-error" class="invalid-feedback">{{ $message }}</div>@enderror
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
            <p class="mt-3 mb-0"><a href="{{ route('profile.edit') }}">Cancel</a></p>
        </div>
    </div>
</div>
@endsection
