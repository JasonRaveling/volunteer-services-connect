{{-- Shared concurrent-edit lock + optimistic-version chrome for editable forms (PLAN §6a).
     Expects: $lockable (the model being edited), $lockRoutePrefix ('volunteers' | 'congregations'
     | 'departments'), $readOnly (bool), $lock (?EditLock — the other holder when read-only). --}}
@php
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
@endphp

@if (session('version_conflict'))
    <div class="alert alert-danger">
        <strong>Someone else saved changes while you were editing.</strong>
        Your entries below were <em>not</em> saved — review them, then Save again to apply
        (this overwrites the other changes), or Cancel.
    </div>
@endif

@if ($readOnly && $lock)
    <div class="alert alert-warning d-flex flex-wrap gap-2 align-items-center">
        <div class="me-auto">
            <strong>{{ $lock->user?->name }}</strong> has been editing this since
            {{ $lock->created_at->timezone(config('app.timezone'))->format('g:i a') }}.
            This page unlocks automatically when they're done.
        </div>
        @if (auth()->user()->is_admin)
            <button type="button" class="btn btn-sm btn-outline-danger" data-force-unlock>Force unlock</button>
        @endif
    </div>
@endif

{{-- Filled by edit-lock.js if the heartbeat finds we've lost the lock. A live region
     that exists from page load, so screen readers announce the message when it appears. --}}
<div data-edit-lock-lost role="alert"></div>
<template id="edit-lock-lost-message">
    <div class="alert alert-danger">
        <p class="mb-2">
            <strong>You no longer have this record locked for editing.</strong>
            Someone else may be editing it now, and saving could fail or overwrite their changes.
        </p>
        <p class="mb-2">Copy anything you've typed that you want to keep, then reload to see the latest version.</p>
        <button type="button" class="btn btn-sm btn-primary" data-edit-lock-reload>Reload page</button>
    </div>
</template>

<input type="hidden" name="version" value="{{ $lockable->version }}">

<div id="edit-lock"
     data-mode="{{ $readOnly ? 'watch' : 'hold' }}"
     data-status-url="{{ route($lockRoutePrefix.'.lock.show', $lockable) }}"
     data-heartbeat-url="{{ route($lockRoutePrefix.'.lock.heartbeat', $lockable) }}"
     data-release-url="{{ route($lockRoutePrefix.'.lock.destroy', $lockable) }}"></div>
