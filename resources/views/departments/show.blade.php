@extends('layouts.app')

@section('title', $department->name)

@section('content')
@php
    $dt = 'text-sm font-medium text-gray-600 dark:text-gray-400';
    $dd = 'm-0 text-sm text-gray-900 dark:text-gray-100';
@endphp
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $department->name }}</h1>
        <x-button :href="route('departments.edit', $department)"><x-icon name="edit" class="size-4" />Edit department</x-button>
    </div>

    <dl class="m-0 grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-[max-content_1fr]">
        <dt class="{{ $dt }}">Overseers</dt>
        <dd class="{{ $dd }}">
            @if ($department->overseers->isEmpty())
                None
            @else
                <ul role="list" class="m-0 list-none space-y-1 p-0">
                    @foreach ($department->overseers as $overseer)
                        <li>{{ $overseer->name }}@if ($overseer->email) ({{ $overseer->email }})@else <span class="text-gray-600 dark:text-gray-400">(no email on file)</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        </dd>
        <dt class="{{ $dt }}">Volunteers</dt>
        <dd class="{{ $dd }}">{{ $department->volunteers_count }}</dd>
        <dt class="{{ $dt }}">Last contacted</dt>
        <dd class="{{ $dd }}">@include('partials.contact-last', ['contactable' => $department])</dd>
    </dl>

    @include('partials.contact-history', ['contactable' => $department, 'contacts' => $contacts])
</div>
@endsection
