{{-- Profile → "Two-factor sign-in" (T-011 §2.1/2.2). Its own section, outside the profile
     form: every action is its own small form or link. --}}
@php
    $tfaOn = $user->hasTwoFactorEnabled();
    $hasApp = $user->hasAuthenticatorApp();
    $keys = $user->passkeys()->orderBy('created_at')->get();
    $codesLeft = $tfaOn ? $user->unusedRecoveryCodeCount() : 0;
    $methodCount = ($hasApp ? 1 : 0) + $keys->count();
    // Dates in the Settings timezone, like the notice emails.
    $tz = \App\Models\Setting::timezone();
    $since = $tfaOn ? $user->twoFactorEnabledSince()?->copy()->tz($tz) : null;
@endphp
{{-- Not <x-card title>: the heading keeps its id (tfa-heading), which links elsewhere use. --}}
<section aria-labelledby="tfa-heading" class="mt-8 overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-4 sm:px-6 dark:border-gray-800">
        <h2 id="tfa-heading" class="m-0 text-base font-semibold text-gray-900 dark:text-gray-100">Two-factor sign-in</h2>
        <p class="m-0 text-sm">Status:
            @if ($tfaOn)
                <x-badge variant="success" icon="on">On</x-badge>
            @else
                <x-badge>Off</x-badge>
            @endif
        </p>
    </div>
    <div class="px-4 py-5 sm:p-6">
        @if (! $tfaOn)
            <p class="m-0">Add a second step when you sign in, so a stolen or guessed password isn't enough to get into your account.</p>

            @if ($user->is_admin)
                <x-alert type="warning" class="mt-4">You're an administrator. We recommend turning on two-factor sign-in.</x-alert>
            @endif
        @elseif ($since)
            <p class="m-0">Turned on {{ $since->format('j M Y') }}.</p>
        @endif

        {{-- Method icons as on the chooser (T-050, T-054); decorative, so the names stay the text. --}}
        <h3 class="mt-8 mb-0 flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-gray-100"><x-icon name="authenticator-app" class="size-5 shrink-0 text-indigo-600 dark:text-indigo-400" />Authenticator app</h3>
        @if ($hasApp)
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="me-auto">Set up {{ $user->two_factor_confirmed_at->copy()->tz($tz)->format('j M Y') }}.</span>
                @if ($keys->isNotEmpty())
                    <form method="POST" action="{{ route('profile.two-factor.app.destroy') }}"
                          data-confirm="Remove the authenticator app? You'll sign in with your security key or a recovery code.">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" size="sm" variant="danger-secondary">Remove authenticator app</x-button>
                    </form>
                @else
                    {{-- The only method: removing it is the same as turning two-factor sign-in off. --}}
                    <x-button :href="route('profile.two-factor.disable')" size="sm" variant="danger-secondary">Remove authenticator app</x-button>
                @endif
            </div>
        @else
            <p class="mt-2 mb-0">Use an app on your phone (or your password manager) to get a 6-digit code.</p>
            <x-button :href="route('profile.two-factor.setup')" variant="primary" class="mt-3">Set up authenticator app</x-button>
        @endif

        <h3 class="mt-8 mb-0 flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-gray-100"><x-icon name="security-key" class="size-5 shrink-0 text-indigo-600 dark:text-indigo-400" />Security keys</h3>
        @if ($keys->isEmpty())
            <p class="mt-2 mb-0">Use a USB, NFC or Bluetooth security key (such as a YubiKey) or a passkey.</p>
        @else
            <ul role="list" class="mt-2 mb-0 list-none divide-y divide-gray-200 p-0 dark:divide-gray-800">
                @foreach ($keys as $key)
                    @php
                        $lastUsed = $key->last_used_at?->copy()->tz($tz);
                        $isLast = $methodCount === 1;
                    @endphp
                    <li class="flex flex-wrap items-center gap-2 py-3">
                        <div class="me-auto min-w-0">
                            <strong class="break-words font-semibold">{{ $key->name }}</strong>
                            <span class="block text-sm text-gray-600 dark:text-gray-400">
                                Added {{ $key->created_at->copy()->tz($tz)->format('j M Y') }} ·
                                Last used {{ $lastUsed ? ($lastUsed->isSameDay(now($tz)) ? 'today' : $lastUsed->format('j M Y')) : 'never' }}
                            </span>
                        </div>
                        <x-button :href="route('profile.two-factor.keys.edit', $key->id)" size="sm" aria-label="Rename {{ $key->name }}">Rename</x-button>
                        <form method="POST" action="{{ route('profile.two-factor.keys.destroy', $key->id) }}"
                              data-confirm="{{ $isLast
                                  ? "Remove '{$key->name}'? It's your only two-factor method, so two-factor sign-in will be turned off."
                                  : "Remove the security key '{$key->name}'? You won't be able to use it to sign in." }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" size="sm" variant="danger-secondary" aria-label="Remove {{ $key->name }}">Remove</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-button :href="route('profile.two-factor.keys.create')" variant="primary" class="mt-3">Add a security key</x-button>

        {{-- Default method (T-116 §2): only with both an app and a key. One radio is always
             checked (the effective default); the button saves (no change-on-input). --}}
        @if ($hasApp && $keys->isNotEmpty())
            @php
                $defaultMethod = $user->defaultTwoFactorMethod();
                $defaultError = $errors->first('two_factor_default');
            @endphp
            <form method="POST" action="{{ route('profile.two-factor.default.update') }}" class="m-0 mt-8">
                @csrf
                @method('PUT')
                <fieldset class="m-0 border-0 p-0" aria-describedby="tfa-default-help{{ $defaultError ? ' tfa-default-error' : '' }}">
                    <legend class="p-0"><h3 class="m-0 text-base font-semibold text-gray-900 dark:text-gray-100">Default sign-in method</h3></legend>
                    <p id="tfa-default-help" class="mt-2 mb-0 text-sm text-gray-600 dark:text-gray-400">We'll ask for this first when you sign in. You can still choose another way on the sign-in page.</p>
                    @if ($defaultError)
                        <p id="tfa-default-error" class="mt-2 mb-0 text-sm text-red-700 dark:text-red-400">{{ $defaultError }}</p>
                    @endif
                    <div class="mt-3 space-y-2">
                        <x-checkbox type="radio" name="two_factor_default" value="app" id="tfa-default-app" label="Authenticator app" :checked="$defaultMethod === 'app'" />
                        <x-checkbox type="radio" name="two_factor_default" value="key" id="tfa-default-key" label="Security key" :checked="$defaultMethod === 'key'" />
                    </div>
                </fieldset>
                <x-button type="submit" class="mt-3">Save default method</x-button>
            </form>
        @endif

        @if ($tfaOn)
            <h3 class="mt-8 mb-0 text-base font-semibold text-gray-900 dark:text-gray-100">Recovery codes</h3>
            @if ($codesLeft === 0)
                <x-alert type="warning" class="mt-2">You have no recovery codes left. Create new ones now.</x-alert>
            @elseif ($codesLeft <= 3)
                <x-alert type="warning" class="mt-2">Only {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left. Create new ones so you don't get locked out.</x-alert>
            @else
                <p class="mt-2 mb-0">{{ $codesLeft }} of {{ \App\Support\TwoFactor::RECOVERY_CODE_COUNT }} recovery codes left. Each code works once, for when you can't use your phone or key.</p>
            @endif
            <x-button :href="route('profile.two-factor.regenerate.confirm')" class="mt-3">Create new recovery codes</x-button>

            <div class="mt-8 border-t border-gray-200 pt-6 dark:border-gray-800">
                <x-button :href="route('profile.two-factor.disable')" variant="danger">Turn off two-factor sign-in</x-button>
            </div>
        @endif
    </div>
</section>
