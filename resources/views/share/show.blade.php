@extends('layouts.public')

@section('title', $department->name.' – Volunteer status')

@section('content')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900">{{ $department->name }}</h1>
    <p class="mt-1 mb-1 text-base/7 text-gray-600">Volunteer status</p>
    @if ($overseerNames)
        <p class="m-0 text-base/7 text-gray-600">Overseer(s): {{ $overseerNames }}</p>
    @endif

    @if (trim($volunteerList) !== '')
        {{-- A light island (data-theme="light"): fixed email-safe colours stay readable on a light surface.
             The generated list starts with a status heading whose inline style (kept for mail
             clients) has a top margin; here only, an !important utility drops it so the top gap
             matches the bottom (T-047). The HTML itself is unchanged. --}}
        <div class="email-text mt-6 overflow-hidden rounded-lg bg-white p-4 text-gray-900 shadow-sm ring-1 ring-gray-200 sm:p-6 [&>:first-child]:mt-0!" data-theme="light">
            {!! $volunteerList !!}
        </div>
    @else
        <p class="mt-6 mb-0 text-base/7 text-gray-600">No volunteers are currently listed for this department.</p>
    @endif
@endsection
