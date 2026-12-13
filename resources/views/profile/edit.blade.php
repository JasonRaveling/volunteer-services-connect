@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Profile</h1>
    <p class="tw:mt-2 tw:mb-0 tw:text-gray-600 tw:dark:text-gray-400">Update your name, email, password and sign-in security.</p>

    <x-error-summary class="tw:mt-6" />

    <x-card title="Your details" class="tw:mt-6">
        <form method="POST" action="{{ route('profile.update') }}" class="tw:space-y-6">
            @csrf
            @method('PUT')

            <x-input name="name" label="Name" :value="$user->name" required autocomplete="name" />
            <x-input name="email" type="email" label="Email" :value="$user->email" required autocomplete="email" />

            <div class="tw:space-y-6 tw:border-t tw:border-gray-200 tw:pt-6 tw:dark:border-gray-800">
                <p class="tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">Leave the new password fields blank to keep your current password.</p>

                <x-input name="current_password" type="password" label="Current password" autocomplete="current-password"
                    help="Needed to change your email or your password." />
                <x-input name="password" type="password" label="New password" autocomplete="new-password"
                    help="At least 8 characters. Changing it signs you out on your other devices." />
                <x-input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" />
            </div>

            <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                <x-button type="submit" variant="primary">Save</x-button>
                <x-link :href="route('dashboard')" class="tw:text-sm">Back to dashboard</x-link>
            </div>
        </form>
    </x-card>

    @include('profile.two-factor._section')
</div>
@endsection
