@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Turn off two-factor sign-in</h1>

    <div class="card">
        <div class="card-body">
            <p>
                Your account will be protected only by your password. Your authenticator app,
                security keys and recovery codes will be removed from {{ app(\App\Support\TwoFactor::class)->issuer() }}.
            </p>
            @if ($user->is_admin)
                <p>As an administrator, we recommend keeping it on.</p>
            @endif

            <form method="POST" action="{{ route('profile.two-factor.destroy') }}">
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
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-danger">Turn off</button>
                    <a href="{{ route('profile.edit') }}" class="btn btn-link">Cancel</a>
                </div>
            </form>

            @if ($user->hasSecurityKeys())
                <form method="POST" action="{{ route('profile.two-factor.destroy') }}" class="mt-3">
                    @csrf
                    @method('DELETE')
                    @include('partials.security-key-button', [
                        'mode' => 'assert',
                        'optionsUrl' => route('profile.two-factor.keys.assertion-options'),
                        'label' => 'Use a security key instead',
                        'class' => 'btn-outline-secondary',
                        'statusId' => 'key-status',
                        'messages' => [
                            'cancelled' => 'The request was cancelled or took too long. Try again, or enter a code instead.',
                            'error' => 'That security key didn\'t work. Try again, or enter a code instead.',
                        ],
                    ])
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
