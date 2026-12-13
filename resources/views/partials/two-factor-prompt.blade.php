{{-- Admin nudge to turn on two-factor sign-in (T-011 §6.1). A labelled region read in
     document order (no role=alert: it isn't urgent). "Not now" hides it for 30 days. --}}
@if (auth()->user()?->shouldSeeTwoFactorPrompt())
    <section aria-labelledby="tfa-prompt-heading" class="tw:mb-6 tw:rounded-md tw:bg-sky-50 tw:p-4 tw:text-sky-800 tw:dark:bg-sky-950 tw:dark:text-sky-300">
        <h2 id="tfa-prompt-heading" class="tw:m-0 tw:text-sm tw:font-semibold">Protect your administrator account.</h2>
        <p class="tw:mt-1 tw:mb-0 tw:text-sm">You can manage users and settings, so we recommend turning on two-factor sign-in.</p>
        <div class="tw:mt-3 tw:flex tw:flex-wrap tw:items-center tw:gap-2">
            <x-button :href="route('profile.two-factor.start')" variant="primary" size="sm">Set up two-factor sign-in</x-button>
            <form method="POST" action="{{ route('profile.two-factor.prompt.dismiss') }}">
                @csrf
                <x-button type="submit" size="sm">Not now</x-button>
            </form>
        </div>
    </section>
@endif
