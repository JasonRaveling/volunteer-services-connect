{{-- Admin nudge to turn on two-factor sign-in (T-011 §6.1). A labelled region read in
     document order (no role=alert: it isn't urgent). "Not now" hides it for 30 days. --}}
@if (auth()->user()?->shouldSeeTwoFactorPrompt())
    <section aria-labelledby="tfa-prompt-heading" class="mb-6 rounded-md bg-sky-50 p-4 text-sky-800 dark:bg-sky-950 dark:text-sky-300">
        <h2 id="tfa-prompt-heading" class="m-0 text-sm font-semibold">Protect your administrator account.</h2>
        <p class="mt-1 mb-0 text-sm">You can manage users and settings, so we recommend turning on two-factor sign-in.</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <x-button :href="route('profile.two-factor.start')" variant="primary" size="sm">Set up two-factor sign-in</x-button>
            <form method="POST" action="{{ route('profile.two-factor.prompt.dismiss') }}">
                @csrf
                <x-button type="submit" size="sm">Not now</x-button>
            </form>
        </div>
    </section>
@endif
