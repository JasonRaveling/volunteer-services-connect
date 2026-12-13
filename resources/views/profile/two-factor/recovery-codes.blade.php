@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-xl tw:px-4 tw:sm:px-6">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">{{ $regenerated ? 'Save your new recovery codes' : 'Save your recovery codes' }}</h1>

    <x-card class="tw:mt-6">
        <p class="tw:m-0">
            If you lose your phone or security key, you can sign in with one of these codes.
            Each code works once. Keep them somewhere safe, such as your password manager or a printed copy.
            <strong class="tw:font-semibold">This is the only time we'll show them.</strong>
        </p>

        {{-- role="list": list semantics survive list-style:none in Safari/VoiceOver (T-018). --}}
        <ol id="recovery-codes" role="list" class="tw:mt-4 tw:mb-0 tw:grid tw:list-none tw:grid-cols-1 tw:gap-2 tw:p-0 tw:font-mono tw:text-lg tw:sm:grid-cols-2"
            data-file-name="vs-connect-recovery-codes.txt"
            data-file-header="{{ $issuer }} recovery codes for {{ $user->email }}, created {{ now()->format('j M Y') }}">
            @foreach ($codes as $code)
                <li class="tw:rounded tw:bg-gray-100 tw:px-3 tw:py-1 tw:text-gray-900 tw:dark:bg-gray-800 tw:dark:text-gray-100">{{ $code }}</li>
            @endforeach
        </ol>

        <div class="tw:mt-4 tw:flex tw:flex-wrap tw:gap-2" data-js-only hidden>
            <x-button data-recovery-download="recovery-codes" data-copy-status="recovery-status">Download as text file</x-button>
            <x-button data-copy-list="recovery-codes" data-copy-done="Recovery codes copied." data-copy-status="recovery-status">Copy all</x-button>
            <x-button data-recovery-print="recovery-codes" data-copy-status="recovery-status">Print</x-button>
        </div>
        <div id="recovery-status" role="status" class="tw:mt-2 tw:text-sm"></div>

        <x-button :href="route('profile.edit')" variant="primary" class="tw:mt-4">I've saved my codes</x-button>
    </x-card>
</div>
@endsection
