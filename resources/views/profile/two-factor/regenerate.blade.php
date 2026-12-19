@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Create new recovery codes</h1>

    <x-card class="mt-6">
        @php $left = auth()->user()->unusedRecoveryCodeCount(); @endphp
        <div class="space-y-4">
            <p>You have {{ $left }} unused recovery {{ Str::plural('code', $left) }} now.</p>
            <p>You'll get 10 new recovery codes. Your old codes will stop working straight away, so save the new ones before you leave the next page.</p>

            <form method="POST" action="{{ route('profile.two-factor.regenerate') }}" class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @csrf
                <x-button type="submit" variant="primary">Create new recovery codes</x-button>
                <x-link :href="route('profile.edit')" class="text-sm">Cancel</x-link>
            </form>
        </div>
    </x-card>
</div>
@endsection
