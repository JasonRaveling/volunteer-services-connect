@extends('layouts.app')

@section('title', $congregation->name)

@section('content')
@php
    $dt = 'text-sm font-medium text-gray-600 dark:text-gray-400';
    $dd = 'm-0 text-sm text-gray-900 dark:text-gray-100';
@endphp
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $congregation->name }}</h1>
        <x-button :href="route('congregations.edit', $congregation)"><x-icon name="edit" class="size-4" />Edit congregation</x-button>
    </div>

    <dl class="m-0 grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-[max-content_1fr]">
        <dt class="{{ $dt }}">Email</dt>
        <dd class="{{ $dd }}">{{ $congregation->email ?: 'No email on file' }}</dd>
        <dt class="{{ $dt }}">Assigned to</dt>
        <dd class="{{ $dd }}">{{ $congregation->assignedUser?->name ?? 'Not assigned' }}</dd>
        <dt class="{{ $dt }}">Volunteers</dt>
        <dd class="{{ $dd }}">{{ $congregation->volunteers_count }}</dd>
        <dt class="{{ $dt }}">Last contacted</dt>
        <dd class="{{ $dd }}">@include('partials.contact-last', ['contactable' => $congregation])</dd>
    </dl>

    @include('partials.contact-history', ['contactable' => $congregation, 'contacts' => $contacts])
</div>
@endsection
