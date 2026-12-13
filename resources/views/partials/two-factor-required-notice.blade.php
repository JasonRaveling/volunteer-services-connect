{{-- Shown on every step of forced set-up (setup page, password confirmation), so the
     reason stays on screen even when the confirm-password step comes first (T-020).
     Warning alert, not dismissible, not live (it's part of the page). --}}
@php $authUser = auth()->user(); @endphp
@if ($authUser && $authUser->mustSetUpTwoFactor())
    <x-alert type="warning" id="tfa-required-notice" class="tw:mb-6" title="Two-factor sign-in is required for your account.">
        Set it up to continue. If you can't set it up now, sign out and contact an administrator.
        <x-slot:actions>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-button type="submit" size="sm">Sign out</x-button>
            </form>
        </x-slot:actions>
    </x-alert>
@endif
