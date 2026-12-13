@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-2">Two-factor sign-in</h1>

                    @if ($throttleSeconds > 0)
                        <div class="alert alert-warning" role="alert">
                            Too many attempts. Wait {{ $throttleSeconds }} seconds, then try again.
                        </div>
                    @endif

                    <p class="mb-1">
                        @if ($method === 'recovery')
                            Enter one of the recovery codes you saved when you set up two-factor sign-in. Each code works once.
                        @elseif ($method === 'key')
                            Use your security key or passkey to finish signing in.
                        @else
                            Enter the 6-digit code from your authenticator app.
                        @endif
                    </p>
                    <div class="d-flex flex-wrap align-items-baseline gap-1 mb-3 text-body-secondary">
                        <span>Signing in as {{ $maskedEmail }} ·</span>
                        <form method="POST" action="{{ route('two-factor.cancel') }}" class="d-inline">
                            @csrf
                            <span>Not you?</span>
                            <button type="submit" class="btn btn-link p-0 align-baseline">Start again</button>
                        </form>
                    </div>

                    <form method="POST" action="{{ route('two-factor.verify') }}">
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
                            <button type="submit" class="btn btn-primary">Continue</button>
                        @endunless
                    </form>

                    <h2 class="h6 mt-4">Other ways to sign in</h2>
                    <ul class="list-unstyled mb-0">
                        @if ($hasKeys && $method !== 'key')
                            <li class="py-1"><a href="{{ route('two-factor.challenge', ['method' => 'key']) }}">Use a security key</a></li>
                        @endif
                        @if ($hasApp && $method !== 'app')
                            <li class="py-1"><a href="{{ route('two-factor.challenge', ['method' => 'app']) }}">Use your authenticator app</a></li>
                        @endif
                        @if ($method !== 'recovery')
                            <li class="py-1"><a href="{{ route('two-factor.challenge', ['method' => 'recovery']) }}">Use a recovery code</a></li>
                        @endif
                    </ul>

                    @if ($method === 'recovery')
                        <p class="text-body-secondary small mt-3 mb-0">
                            Lost your phone, key and recovery codes? Ask an administrator to reset two-factor sign-in for your account.
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
