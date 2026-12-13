{{-- Profile → "Two-factor sign-in" (T-011 §2.1/2.2). Its own section, outside the profile
     form: every action is its own small form or link. --}}
@php
    $tfaOn = $user->hasTwoFactorEnabled();
    $hasApp = $user->hasAuthenticatorApp();
    $keys = $user->webAuthnCredentials()->whereNull('disabled_at')->orderBy('created_at')->get();
    $codesLeft = $tfaOn ? $user->unusedRecoveryCodeCount() : 0;
    $methodCount = ($hasApp ? 1 : 0) + $keys->count();
    // Dates in the Settings timezone, like the notice emails.
    $tz = \App\Models\Setting::get('timezone', config('ivs.default_settings.timezone'));
    $since = $tfaOn ? $user->twoFactorEnabledSince()?->copy()->tz($tz) : null;
@endphp
<section aria-labelledby="tfa-heading" class="card mt-4">
    <div class="card-body">
        <h2 id="tfa-heading" class="h4 mb-2">Two-factor sign-in</h2>
        <p class="mb-2">Status:
            @if ($tfaOn)
                <span class="badge text-bg-success"><span aria-hidden="true">✓ </span>On</span>
            @else
                <span class="badge text-bg-secondary">Off</span>
            @endif
        </p>

        @if (! $tfaOn)
            <p>Add a second step when you sign in, so a stolen or guessed password isn't enough to get into your account.</p>

            @if ($user->is_admin)
                <div class="alert alert-warning">You're an administrator. We recommend turning on two-factor sign-in.</div>
            @endif
        @elseif ($since)
            <p>Turned on {{ $since->format('j M Y') }}.</p>
        @endif

        <h3 class="h5 mt-3">Authenticator app</h3>
        @if ($hasApp)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <span class="me-auto">Set up {{ $user->two_factor_confirmed_at->copy()->tz($tz)->format('j M Y') }}.</span>
                @if ($keys->isNotEmpty())
                    <form method="POST" action="{{ route('profile.two-factor.app.destroy') }}"
                          data-confirm="Remove the authenticator app? You'll sign in with your security key or a recovery code.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove authenticator app</button>
                    </form>
                @else
                    {{-- The only method: removing it is the same as turning two-factor sign-in off. --}}
                    <a href="{{ route('profile.two-factor.disable') }}" class="btn btn-sm btn-outline-danger">Remove authenticator app</a>
                @endif
            </div>
        @else
            <p>Use an app on your phone (or your password manager) to get a 6-digit code.</p>
            <p><a href="{{ route('profile.two-factor.setup') }}" class="btn {{ $tfaOn ? 'btn-outline-primary' : 'btn-primary' }}">Set up authenticator app</a></p>
        @endif

        <h3 class="h5 mt-3">Security keys</h3>
        @if ($keys->isEmpty())
            <p>Use a USB, NFC or Bluetooth security key (such as a YubiKey) or a passkey.</p>
        @else
            <ul class="list-unstyled mb-3">
                @foreach ($keys as $key)
                    @php
                        $lastUsed = $key->last_used_at ? \Illuminate\Support\Carbon::parse($key->last_used_at)->tz($tz) : null;
                        $isLast = $methodCount === 1;
                    @endphp
                    <li class="d-flex flex-wrap align-items-center gap-2 py-2 border-bottom">
                        <div class="me-auto">
                            <strong class="text-break">{{ $key->alias }}</strong>
                            <span class="d-block small text-body-secondary">
                                Added {{ $key->created_at->copy()->tz($tz)->format('j M Y') }} ·
                                Last used {{ $lastUsed ? ($lastUsed->isSameDay(now($tz)) ? 'today' : $lastUsed->format('j M Y')) : 'never' }}
                            </span>
                        </div>
                        <a href="{{ route('profile.two-factor.keys.edit', $key->id) }}" class="btn btn-sm btn-outline-secondary"
                           aria-label="Rename {{ $key->alias }}">Rename</a>
                        <form method="POST" action="{{ route('profile.two-factor.keys.destroy', $key->id) }}"
                              data-confirm="{{ $isLast
                                  ? "Remove '{$key->alias}'? It's your only two-factor method, so two-factor sign-in will be turned off."
                                  : "Remove the security key '{$key->alias}'? You won't be able to use it to sign in." }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $key->alias }}">Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <p><a href="{{ route('profile.two-factor.keys.create') }}" class="btn btn-outline-primary">Add a security key</a></p>

        @if ($tfaOn)
            <h3 class="h5 mt-3">Recovery codes</h3>
            @if ($codesLeft === 0)
                <div class="alert alert-warning">You have no recovery codes left. Create new ones now.</div>
            @elseif ($codesLeft <= 3)
                <div class="alert alert-warning">Only {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left. Create new ones so you don't get locked out.</div>
            @else
                <p>{{ $codesLeft }} of {{ \App\Support\TwoFactor::RECOVERY_CODE_COUNT }} recovery codes left. Each code works once, for when you can't use your phone or key.</p>
            @endif
            <a href="{{ route('profile.two-factor.regenerate.confirm') }}" class="btn btn-outline-primary">Create new recovery codes</a>

            <hr class="my-4">
            <a href="{{ route('profile.two-factor.disable') }}" class="btn btn-outline-danger">Turn off two-factor sign-in</a>
        @endif
    </div>
</section>
