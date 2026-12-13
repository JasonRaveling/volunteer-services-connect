@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Settings</h1>
    <p class="tw:mt-1 tw:mb-6 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">Application-wide settings — these apply to everyone.</p>

    <x-error-summary class="tw:mb-6" />

    <form method="POST" action="{{ route('settings.update') }}" class="tw:m-0 tw:max-w-xl">
        @csrf
        @method('PUT')

        <div class="tw:space-y-6">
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
                <p id="response_due_date-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">
                    Inserted into emails via the <code class="tw:rounded tw:bg-gray-100 tw:px-1.5 tw:py-0.5 tw:font-mono tw:text-sm tw:text-gray-900 tw:dark:bg-gray-800 tw:dark:text-gray-100">@{{ response_due_date }}</code> variable (shown as e.g. “May 15”).
                </p>
            </div>
        </div>

        <div class="tw:mt-8 tw:flex tw:flex-wrap tw:items-center tw:gap-3">
            <x-button variant="primary" type="submit">Save settings</x-button>
            <x-button variant="link" :href="route('dashboard')">Back to dashboard</x-button>
        </div>
    </form>
</div>
@endsection
