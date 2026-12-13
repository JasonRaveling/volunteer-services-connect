{{-- Shown on every step of forced set-up (setup page, password confirmation), so the
     reason stays on screen even when the confirm-password step comes first (T-020). --}}
@php $authUser = auth()->user(); @endphp
@if ($authUser && $authUser->mustUseTwoFactor() && ! $authUser->hasTwoFactorEnabled())
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" id="tfa-required-notice">
        <p class="mb-0 me-auto">
            <strong>Two-factor sign-in is required for your account.</strong> Set it up to continue.
            If you can't set it up now, sign out and contact an administrator.
        </p>
        <form method="POST" action="{{ route('logout') }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary">Sign out</button>
        </form>
    </div>
@endif
