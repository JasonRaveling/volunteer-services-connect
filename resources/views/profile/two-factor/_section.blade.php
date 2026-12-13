{{-- Profile → "Two-factor sign-in" (T-011 §2.1/2.2). Its own section, outside the profile
     form: every action is its own small form or link. --}}
@php
    $tfaOn = $user->hasTwoFactorEnabled();
    $hasApp = $user->hasAuthenticatorApp();
    $keys = $user->passkeys()->orderBy('created_at')->get();
    $codesLeft = $tfaOn ? $user->unusedRecoveryCodeCount() : 0;
    $methodCount = ($hasApp ? 1 : 0) + $keys->count();
    // Dates in the Settings timezone, like the notice emails.
    $tz = \App\Models\Setting::get('timezone', config('ivs.default_settings.timezone'));
    $since = $tfaOn ? $user->twoFactorEnabledSince()?->copy()->tz($tz) : null;
@endphp
{{-- Not <x-card title>: the heading keeps its id (tfa-heading), which links elsewhere use. --}}
<section aria-labelledby="tfa-heading" class="tw:mt-8 tw:overflow-hidden tw:rounded-lg tw:bg-white tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800">
    <div class="tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-2 tw:border-b tw:border-gray-200 tw:px-4 tw:py-4 tw:sm:px-6 tw:dark:border-gray-800">
        <h2 id="tfa-heading" class="tw:m-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Two-factor sign-in</h2>
        <p class="tw:m-0 tw:text-sm">Status:
            @if ($tfaOn)
                <x-badge variant="success" icon="on">On</x-badge>
            @else
                <x-badge>Off</x-badge>
            @endif
        </p>
    </div>
    <div class="tw:px-4 tw:py-5 tw:sm:p-6">
        @if (! $tfaOn)
            <p class="tw:m-0">Add a second step when you sign in, so a stolen or guessed password isn't enough to get into your account.</p>

            @if ($user->is_admin)
                <x-alert type="warning" class="tw:mt-4">You're an administrator. We recommend turning on two-factor sign-in.</x-alert>
            @endif
        @elseif ($since)
            <p class="tw:m-0">Turned on {{ $since->format('j M Y') }}.</p>
        @endif

        <h3 class="tw:mt-8 tw:mb-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Authenticator app</h3>
        @if ($hasApp)
            <div class="tw:mt-2 tw:flex tw:flex-wrap tw:items-center tw:gap-2">
                <span class="tw:me-auto">Set up {{ $user->two_factor_confirmed_at->copy()->tz($tz)->format('j M Y') }}.</span>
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
            <p class="tw:mt-2 tw:mb-0">Use an app on your phone (or your password manager) to get a 6-digit code.</p>
            <x-button :href="route('profile.two-factor.setup')" :variant="$tfaOn ? 'secondary' : 'primary'" class="tw:mt-3">Set up authenticator app</x-button>
        @endif

        <h3 class="tw:mt-8 tw:mb-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Security keys</h3>
        @if ($keys->isEmpty())
            <p class="tw:mt-2 tw:mb-0">Use a USB, NFC or Bluetooth security key (such as a YubiKey) or a passkey.</p>
        @else
            <ul role="list" class="tw:mt-2 tw:mb-0 tw:list-none tw:divide-y tw:divide-gray-200 tw:p-0 tw:dark:divide-gray-800">
                @foreach ($keys as $key)
                    @php
                        $lastUsed = $key->last_used_at?->copy()->tz($tz);
                        $isLast = $methodCount === 1;
                    @endphp
                    <li class="tw:flex tw:flex-wrap tw:items-center tw:gap-2 tw:py-3">
                        <div class="tw:me-auto tw:min-w-0">
                            <strong class="tw:break-words tw:font-semibold">{{ $key->name }}</strong>
                            <span class="tw:block tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">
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
        <x-button :href="route('profile.two-factor.keys.create')" class="tw:mt-3">Add a security key</x-button>

        @if ($tfaOn)
            <h3 class="tw:mt-8 tw:mb-0 tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Recovery codes</h3>
            @if ($codesLeft === 0)
                <x-alert type="warning" class="tw:mt-2">You have no recovery codes left. Create new ones now.</x-alert>
            @elseif ($codesLeft <= 3)
                <x-alert type="warning" class="tw:mt-2">Only {{ $codesLeft }} recovery {{ Str::plural('code', $codesLeft) }} left. Create new ones so you don't get locked out.</x-alert>
            @else
                <p class="tw:mt-2 tw:mb-0">{{ $codesLeft }} of {{ \App\Support\TwoFactor::RECOVERY_CODE_COUNT }} recovery codes left. Each code works once, for when you can't use your phone or key.</p>
            @endif
            <x-button :href="route('profile.two-factor.regenerate.confirm')" class="tw:mt-3">Create new recovery codes</x-button>

            <div class="tw:mt-8 tw:border-t tw:border-gray-200 tw:pt-6 tw:dark:border-gray-800">
                <x-button :href="route('profile.two-factor.disable')" variant="danger">Turn off two-factor sign-in</x-button>
            </div>
        @endif
    </div>
</section>
