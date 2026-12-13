@extends('layouts.public')

@section('title', $department->name.' – Volunteer status')

@section('content')
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900">{{ $department->name }}</h1>
    <p class="tw:mt-1 tw:mb-1 tw:text-base/7 tw:text-gray-600">Volunteer status</p>
    @if ($overseerNames)
        <p class="tw:m-0 tw:text-base/7 tw:text-gray-600">Overseer(s): {{ $overseerNames }}</p>
    @endif

    @if (trim($volunteerList) !== '')
        {{-- A light island (data-theme + data-bs-theme="light"): fixed email-safe colours stay readable on a light surface. --}}
        <div class="email-text tw:mt-6 tw:overflow-hidden tw:rounded-lg tw:bg-white tw:p-4 tw:text-gray-900 tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:sm:p-6" data-theme="light" data-bs-theme="light">
            {!! $volunteerList !!}
        </div>
    @else
        <p class="tw:mt-6 tw:mb-0 tw:text-base/7 tw:text-gray-600">No volunteers are currently listed for this department.</p>
    @endif
@endsection
