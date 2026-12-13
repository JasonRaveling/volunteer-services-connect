@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $regenerated ? 'Save your new recovery codes' : 'Save your recovery codes' }}</h1>

    <x-card class="mt-6">
        <p class="m-0">
            If you lose your phone or security key, you can sign in with one of these codes.
            Each code works once. Keep them somewhere safe, such as your password manager or a printed copy.
            <strong class="font-semibold">This is the only time we'll show them.</strong>
        </p>

        {{-- role="list": list semantics survive list-style:none in Safari/VoiceOver (T-018). --}}
        <ol id="recovery-codes" role="list" class="mt-4 mb-0 grid list-none grid-cols-1 gap-2 p-0 font-mono text-lg sm:grid-cols-2"
            data-file-name="vs-connect-recovery-codes.txt"
            data-file-header="{{ $issuer }} recovery codes for {{ $user->email }}, created {{ now()->format('j M Y') }}">
            @foreach ($codes as $code)
                <li class="rounded bg-gray-100 px-3 py-1 text-gray-900 dark:bg-gray-800 dark:text-gray-100">{{ $code }}</li>
            @endforeach
        </ol>

        <div class="mt-4 flex flex-wrap gap-2" data-js-only hidden>
            <x-button data-recovery-download="recovery-codes" data-copy-status="recovery-status">Download as text file</x-button>
            <x-button data-copy-list="recovery-codes" data-copy-done="Recovery codes copied." data-copy-status="recovery-status">Copy all</x-button>
            <x-button data-recovery-print="recovery-codes" data-copy-status="recovery-status">Print</x-button>
        </div>
        <div id="recovery-status" role="status" class="mt-2 text-sm"></div>

        <x-button :href="route('profile.edit')" variant="primary" class="mt-4">I've saved my codes</x-button>
    </x-card>
</div>
@endsection
