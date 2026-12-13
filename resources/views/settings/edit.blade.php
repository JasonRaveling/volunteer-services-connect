@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Settings</h1>
    <p class="mt-1 mb-6 text-base/7 text-gray-600 dark:text-gray-400">Application-wide settings — these apply to everyone.</p>

    <x-error-summary class="mb-6" />

    <form method="POST" action="{{ route('settings.update') }}" class="m-0 max-w-xl">
        @csrf
        @method('PUT')

        <div class="space-y-6">
            <x-input name="tool_name" label="Tool name" :value="$settings['tool_name']" required
                help="Shown in the navbar and the browser tab." />

            <x-select name="timezone" label="Timezone" required help="Used when showing “last updated” dates.">
                @foreach ($timezones as $tz)
                    <option value="{{ $tz }}" @selected(old('timezone', $settings['timezone']) === $tz)>{{ $tz }}</option>
                @endforeach
            </x-select>

            <x-select name="time_format" label="Date format" required help="How “last updated” dates appear in the app and generated emails.">
                @foreach ($timeFormats as $format => $preview)
                    <option value="{{ $format }}" @selected(old('time_format', $settings['time_format']) === $format)>{{ $preview }}</option>
                @endforeach
            </x-select>

            <div>
                <x-input type="datetime-local" name="response_due_date" label="Response due date" :value="$settings['response_due_date']" required :full="false"
                    aria-describedby="response_due_date-help" />
                <p id="response_due_date-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">
                    Inserted into emails via the <code class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-sm text-gray-900 dark:bg-gray-800 dark:text-gray-100">@{{ response_due_date }}</code> variable (shown as e.g. “May 15”).
                </p>
            </div>
        </div>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <x-button variant="primary" type="submit">Save settings</x-button>
            <x-button variant="link" :href="route('dashboard')">Back to dashboard</x-button>
        </div>
    </form>
</div>
@endsection
