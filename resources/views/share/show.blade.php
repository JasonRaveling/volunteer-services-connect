@extends('layouts.public')

@section('title', $department->name.' – Volunteer status')

@section('content')
    <h1 class="h3 mb-1">{{ $department->name }}</h1>
    <p class="text-body-secondary mb-1">Volunteer status</p>
    @if ($overseerNames)
        <p class="text-body-secondary">Overseer(s): {{ $overseerNames }}</p>
    @endif

    @if (trim($volunteerList) !== '')
        {{-- data-bs-theme="light": fixed email-safe colours stay readable on a light surface. --}}
        <div class="card mt-3" data-bs-theme="light">
            <div class="card-body email-text">
                {!! $volunteerList !!}
            </div>
        </div>
    @else
        <p class="text-body-secondary mt-3">No volunteers are currently listed for this department.</p>
    @endif
@endsection
