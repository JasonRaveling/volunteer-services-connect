@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Create new recovery codes</h1>

    <x-card class="tw:mt-6">
        @php $left = auth()->user()->unusedRecoveryCodeCount(); @endphp
        <div class="tw:space-y-4">
            <p>You have {{ $left }} unused recovery {{ Str::plural('code', $left) }} now.</p>
            <p>You'll get 10 new recovery codes. Your old codes will stop working straight away, so save the new ones before you leave the next page.</p>

            <form method="POST" action="{{ route('profile.two-factor.regenerate') }}" class="tw:flex tw:flex-wrap tw:items-center tw:gap-x-4 tw:gap-y-2">
                @csrf
                <x-button type="submit" variant="primary">Create new recovery codes</x-button>
                <x-link :href="route('profile.edit')" class="tw:text-sm">Cancel</x-link>
            </form>
        </div>
    </x-card>
</div>
@endsection
