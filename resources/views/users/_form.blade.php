@php $user = $user ?? null; @endphp

<x-error-summary />

<div class="tw:mt-6 tw:space-y-6">
    <x-input name="name" label="Name" :value="$user?->name" required />
    <x-input type="email" name="email" label="Email" :value="$user?->email" required />
    <x-input type="password" name="password" label="Password" autocomplete="new-password" :required="! $user"
        :help="$user ? 'Leave blank to keep the current password.' : null" />
    <x-input type="password" name="password_confirmation" label="Confirm password" autocomplete="new-password" />
    <x-checkbox name="is_admin" label="Administrator" :checked="(bool) old('is_admin', $user?->is_admin)"
        help="Administrators can manage users and settings." />
</div>

<div class="tw:mt-8 tw:flex tw:flex-wrap tw:items-center tw:gap-3">
    <x-button variant="primary" type="submit">Save</x-button>
    <x-button variant="link" :href="route('users.index')">Cancel</x-button>
</div>
