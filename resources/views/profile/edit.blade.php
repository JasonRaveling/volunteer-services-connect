@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Profile</h1>
    <p class="mt-2 mb-0 text-gray-600 dark:text-gray-400">Update your name, email, password and sign-in security.</p>

    <x-error-summary class="mt-6" :fields="['two_factor_default' => 'tfa-default-app']" />

    <x-card title="Your details" class="mt-6">
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <x-input name="name" label="Name" :value="$user->name" required autocomplete="name" />
            <x-input name="email" type="email" label="Email" :value="$user->email" required autocomplete="email" />

            <div class="space-y-6 border-t border-gray-200 pt-6 dark:border-gray-800">
                <p class="text-sm text-gray-600 dark:text-gray-400">Leave the new password fields blank to keep your current password.</p>

                <x-input name="current_password" type="password" label="Current password" autocomplete="current-password"
                    help="Needed to change your email or your password." />
                <x-input name="password" type="password" label="New password" autocomplete="new-password"
                    help="At least 8 characters. Changing it signs you out on your other devices." />
                <x-input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" />
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-button type="submit" variant="primary">Save</x-button>
                <x-button variant="link" :href="route('dashboard')">Back to dashboard</x-button>
            </div>
        </form>
    </x-card>

    @include('profile.two-factor._section')
</div>
@endsection
