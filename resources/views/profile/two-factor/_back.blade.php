{{-- "Back to profile", or during forced set-up (profile not reachable) "Choose another way"
     back to the chooser (T-042). --}}
<p class="m-0 mb-4 text-sm">
    @if (auth()->user()->mustSetUpTwoFactor())
        <x-link :href="route('profile.two-factor.start')" class="inline-flex items-center gap-1"><x-icon name="back" />Choose another way</x-link>
    @else
        <x-link :href="route('profile.edit')" class="inline-flex items-center gap-1"><x-icon name="back" />Back to profile</x-link>
    @endif
</p>
