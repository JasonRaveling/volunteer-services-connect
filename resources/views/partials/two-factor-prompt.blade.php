{{-- Admin nudge to turn on two-factor sign-in (T-011 §6.1). A labelled region read in
     document order (no role=alert: it isn't urgent). "Not now" hides it for 30 days. --}}
@if (auth()->user()?->shouldSeeTwoFactorPrompt())
    <section class="alert alert-info" aria-labelledby="tfa-prompt-heading">
        <h2 id="tfa-prompt-heading" class="h6 mb-1">Protect your administrator account.</h2>
        <p class="mb-2">You can manage users and settings, so we recommend turning on two-factor sign-in.</p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('profile.two-factor.setup') }}" class="btn btn-sm btn-primary">Set up two-factor sign-in</a>
            <form method="POST" action="{{ route('profile.two-factor.prompt.dismiss') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-link">Not now</button>
            </form>
        </div>
    </section>
@endif
