{{-- Shared concurrent-edit lock + optimistic-version chrome for editable forms (PLAN §6a).
     Expects: $lockable (the model being edited), $lockRoutePrefix ('volunteers' | 'congregations'
     | 'departments'), $readOnly (bool), $lock (?EditLock — the other holder when read-only).
     Tailwind components (T-043); they also render correctly inside the Bootstrap pages that
     still include this partial (congregations, departments) until phase 4d. --}}
@php
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
@endphp

@if (session('version_conflict'))
    <x-alert type="danger" title="Someone else saved changes while you were editing." live>
        Your entries below were <em>not</em> saved — review them, then Save again to apply
        (this overwrites the other changes), or Cancel.
    </x-alert>
@endif

@if ($readOnly && $lock)
    <x-alert type="warning">
        <strong>{{ $lock->user?->name }}</strong> has been editing this since
        {{ $lock->created_at->timezone(config('app.timezone'))->format('g:i a') }}.
        This page unlocks automatically when they're done.
        @if (auth()->user()->is_admin)
            <x-slot:actions>
                <x-button size="sm" variant="danger" data-force-unlock>Force unlock</x-button>
            </x-slot:actions>
        @endif
    </x-alert>
@endif

{{-- Filled by edit-lock.js if the heartbeat finds we've lost the lock. A live region
     that exists from page load, so screen readers announce the message when it appears. --}}
<div data-edit-lock-lost role="alert"></div>
<template id="edit-lock-lost-message">
    <x-alert type="danger" title="You no longer have this record locked for editing.">
        <p class="tw:mt-0 tw:mb-2">Someone else may be editing it now, and saving could fail or overwrite their changes.</p>
        <p class="tw:m-0">Copy anything you've typed that you want to keep, then reload to see the latest version.</p>
        <x-slot:actions>
            <x-button size="sm" data-edit-lock-reload>Reload page</x-button>
        </x-slot:actions>
    </x-alert>
</template>

<input type="hidden" name="version" value="{{ $lockable->version }}">

<div id="edit-lock"
     data-mode="{{ $readOnly ? 'watch' : 'hold' }}"
     data-status-url="{{ route($lockRoutePrefix.'.lock.show', $lockable) }}"
     data-heartbeat-url="{{ route($lockRoutePrefix.'.lock.heartbeat', $lockable) }}"
     data-release-url="{{ route($lockRoutePrefix.'.lock.destroy', $lockable) }}"></div>
