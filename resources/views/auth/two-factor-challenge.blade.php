@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Two-factor sign-in</h1>

    <x-card class="tw:mt-6">
        <div class="tw:space-y-4">
            @if ($throttleSeconds > 0)
                <x-alert type="warning" live>Too many attempts. Wait {{ $throttleSeconds }} seconds, then try again.</x-alert>
            @endif

            <p>
                @if ($method === 'recovery')
                    Enter one of the recovery codes you saved when you set up two-factor sign-in. Each code works once.
                @elseif ($method === 'key')
                    Use your security key or passkey to finish signing in.
                @else
                    Enter the 6-digit code from your authenticator app.
                @endif
            </p>
            <div class="tw:flex tw:flex-wrap tw:items-baseline tw:gap-x-1 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">
                <span>Signing in as {{ $maskedEmail }} ·</span>
                <form method="POST" action="{{ route('two-factor.cancel') }}" class="tw:inline">
                    @csrf
                    <span>Not you?</span>
                    <button type="submit" class="tw:cursor-pointer tw:border-0 tw:bg-transparent tw:p-0 tw:font-medium tw:text-indigo-600 tw:underline tw:underline-offset-2 tw:hover:text-indigo-700 tw:dark:text-indigo-400 tw:dark:hover:text-indigo-300">Start again</button>
                </form>
            </div>

            <form method="POST" action="{{ route('two-factor.verify') }}" class="tw:space-y-4">
                @csrf
                <input type="hidden" name="method" value="{{ $method }}">

                @if ($method === 'key')
                    {{-- No automatic prompt on load: the user starts it with the button. --}}
                    @include('partials.security-key-button', [
                        'mode' => 'assert',
                        'optionsUrl' => route('two-factor.key-options'),
                        'label' => 'Use security key',
                        'statusId' => 'key-status',
                        'autofocus' => true,
                        'messages' => [
                            'cancelled' => 'Sign-in with your security key didn\'t finish. It may have been cancelled, taken too long, or the key isn\'t registered to your account. Try again, or choose another way below.',
                            'error' => 'That security key didn\'t work. Try again, or choose another way below.',
                        ],
                    ])
                @elseif ($method === 'recovery')
                    @include('partials.code-field', [
                        'name' => 'recovery_code',
                        'label' => 'Recovery code',
                        'hint' => 'It looks like abcde-fghjk.',
                        'autocomplete' => 'off',
                        'inputmode' => 'text',
                        'autofocus' => true,
                    ])
                @else
                    @include('partials.code-field', [
                        'name' => 'code',
                        'label' => '6-digit code',
                        'autocomplete' => 'one-time-code',
                        'inputmode' => 'numeric',
                        'autofocus' => true,
                    ])
                @endif

                @unless ($method === 'key')
                    <x-button type="submit" variant="primary">Continue</x-button>
                @endunless
            </form>
        </div>

        <h2 class="tw:mt-8 tw:mb-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Other ways to sign in</h2>
        <ul role="list" class="tw:mt-2 tw:mb-0 tw:list-none tw:space-y-2 tw:p-0">
            @if ($hasKeys && $method !== 'key')
                <li><x-link :href="route('two-factor.challenge', ['method' => 'key'])">Use a security key</x-link></li>
            @endif
            @if ($hasApp && $method !== 'app')
                <li><x-link :href="route('two-factor.challenge', ['method' => 'app'])">Use your authenticator app</x-link></li>
            @endif
            @if ($method !== 'recovery')
                <li><x-link :href="route('two-factor.challenge', ['method' => 'recovery'])">Use a recovery code</x-link></li>
            @endif
        </ul>

        @if ($method === 'recovery')
            <p class="tw:mt-4 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">
                Lost your phone, key and recovery codes? Ask an administrator to reset two-factor sign-in for your account.
            </p>
        @endif
    </x-card>
</div>
@endsection
