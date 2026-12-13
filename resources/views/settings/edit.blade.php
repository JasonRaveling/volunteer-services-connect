@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-1">Settings</h1>
    <p class="text-body-secondary">Application-wide settings — these apply to everyone.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('settings.update') }}" style="max-width: 40rem;">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="tool_name" class="form-label">Tool name</label>
            <input type="text" id="tool_name" name="tool_name" class="form-control" value="{{ old('tool_name', $settings['tool_name']) }}" required>
            <div class="form-text">Shown in the navbar and the browser tab.</div>
        </div>

        <div class="mb-3">
            <label for="timezone" class="form-label">Timezone</label>
            <select id="timezone" name="timezone" class="form-select" required>
                @foreach ($timezones as $tz)
                    <option value="{{ $tz }}" @selected(old('timezone', $settings['timezone']) === $tz)>{{ $tz }}</option>
                @endforeach
            </select>
            <div class="form-text">Used when showing “last updated” dates.</div>
        </div>

        <div class="mb-3">
            <label for="time_format" class="form-label">Date format</label>
            <select id="time_format" name="time_format" class="form-select" required>
                @foreach ($timeFormats as $format => $preview)
                    <option value="{{ $format }}" @selected(old('time_format', $settings['time_format']) === $format)>{{ $preview }}</option>
                @endforeach
            </select>
            <div class="form-text">How “last updated” dates appear in the app and generated emails.</div>
        </div>

        <div class="mb-3">
            <label for="response_due_date" class="form-label">Response due date</label>
            <input type="datetime-local" id="response_due_date" name="response_due_date" class="form-control" value="{{ old('response_due_date', $settings['response_due_date']) }}" required>
            <div class="form-text">Inserted into emails via the <code>@{{ response_due_date }}</code> variable (shown as e.g. “May 15”).</div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save settings</button>
            <a href="{{ route('dashboard') }}" class="btn btn-link">Back to dashboard</a>
        </div>
    </form>
</div>
@endsection
