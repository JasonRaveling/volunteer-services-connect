{{-- "Back to profile", or during forced set-up (profile not reachable) "Choose another way"
     back to the chooser (T-042). --}}
<p class="tw:m-0 tw:mb-4 tw:text-sm">
    @if (auth()->user()->mustSetUpTwoFactor())
        <x-link :href="route('profile.two-factor.start')" class="tw:inline-flex tw:items-center tw:gap-1"><x-icon name="back" />Choose another way</x-link>
    @else
        <x-link :href="route('profile.edit')" class="tw:inline-flex tw:items-center tw:gap-1"><x-icon name="back" />Back to profile</x-link>
    @endif
</p>
