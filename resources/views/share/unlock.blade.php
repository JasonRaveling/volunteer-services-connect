@extends('layouts.public')

@section('title', 'Enter passphrase')

@section('content')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Enter passphrase</h1>
    @php($lockMinutes = max(1, (int) config('ivs.share_unlock_lifetime', 20)))
    <p class="mt-1 mb-6 text-base/7 text-gray-600 dark:text-gray-400">This shared page is protected. For privacy, it locks again after {{ trans_choice('{1} 1 minute|[2,*] :count minutes', $lockMinutes) }} without use.</p>

    {{-- An old unlock cookie that no longer matches: the passphrase (or link) was changed (T-112). --}}
    @if ($passphraseChanged ?? false)
        <x-alert id="passphrase-changed" class="mb-6 max-w-xl">The passphrase for this page has changed. Ask the person who shared it with you for the new one.</x-alert>
    @endif

    @include('partials.stale-form-notice', ['class' => 'mb-6 max-w-xl'])

    <form method="POST" action="{{ route('share.unlock', $token) }}" class="m-0 max-w-sm space-y-4">
        @csrf
        <x-input type="password" name="passphrase" label="Passphrase" autofocus required autocomplete="off"
            :aria-describedby="trim((($passphraseChanged ?? false) ? 'passphrase-changed ' : '').(session(\App\Support\StaleFormRedirect::SESSION_KEY) ? 'stale-form-notice' : '')) ?: null" />
        <x-button variant="primary" type="submit">View</x-button>
    </form>
@endsection
