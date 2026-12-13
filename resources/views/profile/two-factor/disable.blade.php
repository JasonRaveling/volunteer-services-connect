@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Turn off two-factor sign-in</h1>

    <x-card class="tw:mt-6">
        <div class="tw:space-y-4">
            <p>
                Your account will be protected only by your password. Your authenticator app,
                security keys and recovery codes will be removed from {{ app(\App\Support\TwoFactor::class)->issuer() }}.
            </p>
            @if ($user->is_admin)
                <p>As an administrator, we recommend keeping it on.</p>
            @endif

            <form method="POST" action="{{ route('profile.two-factor.destroy') }}" class="tw:space-y-4">
                @csrf
                @method('DELETE')
                @php $appOn = $user->hasAuthenticatorApp(); @endphp
                @include('partials.code-field', [
                    'name' => 'code',
                    'label' => $appOn ? 'Code from your authenticator app, or a recovery code' : 'Recovery code',
                    'hint' => $appOn ? 'Lost your phone? Use a recovery code.' : 'Or use your security key below.',
                    'autocomplete' => $appOn ? 'one-time-code' : 'off',
                    'inputmode' => 'text',
                    'autofocus' => true,
                ])
                <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                    <x-button type="submit" variant="danger">Turn off</x-button>
                    <x-link :href="route('profile.edit')" class="tw:text-sm">Cancel</x-link>
                </div>
            </form>

            @if ($user->hasSecurityKeys())
                <form method="POST" action="{{ route('profile.two-factor.destroy') }}" class="tw:border-t tw:border-gray-200 tw:pt-4 tw:dark:border-gray-800">
                    @csrf
                    @method('DELETE')
                    @include('partials.security-key-button', [
                        'mode' => 'assert',
                        'optionsUrl' => route('profile.two-factor.keys.assertion-options'),
                        'label' => 'Use a security key instead',
                        'variant' => 'secondary',
                        'statusId' => 'key-status',
                        'messages' => [
                            'cancelled' => 'The request was cancelled or took too long. Try again, or enter a code instead.',
                            'error' => 'That security key didn\'t work. Try again, or enter a code instead.',
                        ],
                    ])
                </form>
            @endif
        </div>
    </x-card>
</div>
@endsection
