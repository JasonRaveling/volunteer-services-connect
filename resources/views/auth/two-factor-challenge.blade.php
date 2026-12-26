@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Two-factor sign-in</h1>

    <x-card class="mt-6">
        <div class="space-y-4">
            @if ($throttleSeconds > 0)
                <x-alert type="warning" live>Too many attempts. Wait {{ $throttleSeconds }} seconds, then try again.</x-alert>
            @endif

            <p>
                @if ($method === 'recovery')
                    Enter one of the recovery codes you saved when you set up two-factor sign-in. Each code works once.
                @elseif ($method === 'key' && $autoStart)
                    Your browser will ask for your security key or passkey. If nothing appears, select Use security key.
                @elseif ($method === 'key')
                    Use your security key or passkey to finish signing in.
                @else
                    Enter the 6-digit code from your authenticator app.
                @endif
            </p>
            <div class="flex flex-wrap items-baseline gap-x-1 text-sm text-gray-600 dark:text-gray-400">
                <span>Signing in as {{ $maskedEmail }} ·</span>
                <form method="POST" action="{{ route('two-factor.cancel') }}" class="inline">
                    @csrf
                    <span>Not you?</span>
                    <button type="submit" class="cursor-pointer border-0 bg-transparent p-0 font-medium text-indigo-600 underline underline-offset-2 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300">Start again</button>
                </form>
            </div>

            <form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="method" value="{{ $method }}">

                @if ($method === 'key')
                    {{-- T-116: the prompt starts by itself once on arrival ($autoStart: not after a
                         failed try, not while throttled); the button stays for every retry. --}}
                    @include('partials.security-key-button', [
                        'autostart' => $autoStart,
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

        <h2 class="mt-8 mb-0 text-base font-semibold text-gray-900 dark:text-gray-100">Other ways to sign in</h2>
        <ul role="list" class="mt-2 mb-0 list-none space-y-2 p-0">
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
            <p class="mt-4 mb-0 text-sm text-gray-600 dark:text-gray-400">
                Lost your phone, key and recovery codes? Ask an administrator to reset two-factor sign-in for your account.
            </p>
        @endif
    </x-card>
</div>
@endsection
