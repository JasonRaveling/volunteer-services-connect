@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:mt-0 tw:mb-6 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Emails</h1>

    @include('partials.two-factor-prompt')

    @if (session()->has('recovery_codes_left'))
        @php $left = (int) session('recovery_codes_left'); @endphp
        <x-alert type="warning" class="tw:mb-6">
            You signed in with a recovery code. You have {{ $left }} left.
            If you've lost your phone or key, set up two-factor sign-in again from your
            <a href="{{ route('profile.edit') }}#tfa-heading" class="tw:font-medium tw:text-current tw:underline tw:underline-offset-2">profile</a>.
        </x-alert>
    @endif

    <x-tabs label="Email type">
        <x-tabs.tab id="boe-tab" panel="boe-pane" selected>Bodies of Elders</x-tabs.tab>
        <x-tabs.tab id="overseer-tab" panel="overseer-pane">Departments</x-tabs.tab>
    </x-tabs>

    {{-- Bodies of Elders: approval request per congregation --}}
    <x-tabs.panel id="boe-pane" tab="boe-tab" selected>
        <p class="tw:mt-0 tw:mb-4 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">
            Expand a congregation to view the email requesting approval of its volunteers, then copy the text into an email.
        </p>

        @if ($boeGroups)
            <x-accordion id="boe-accordion">
                @foreach ($boeGroups as $i => $group)
                    @php $open = $group['unknown'] && $openUnknown; @endphp
                    <x-accordion.item id="boe-{{ $i }}" :level="2" :open="$open" :autofocus="$open">
                        <x-slot:title>
                            {{ $group['name'] }}
                            @if ($group['unknown'])
                                <x-badge variant="warning">Assign congregations ({{ count($group['volunteers']) }})</x-badge>
                            @endif
                        </x-slot:title>

                        @if ($group['unknown'])
                            @include('partials.unknown-congregation', ['volunteers' => $group['volunteers']])
                        @else
                            @if ($group['email'])
                                <x-copy-field id="boe-{{ $i }}-to" label="To" :value="$group['email']" :button-label="'Copy email address for '.$group['name']" class="tw:mb-4" />
                            @else
                                <x-copy-field id="boe-{{ $i }}-to" label="To" value="No email on file for this congregation." copy="" :button-label="'No email to copy for '.$group['name']" disabled class="tw:mb-4" />
                            @endif

                            <x-copy-field id="boe-{{ $i }}-subject" label="Subject" :value="$group['subject']" :button-label="'Copy subject for '.$group['name']" class="tw:mb-4" />

                            @include('partials.email-body', ['body' => $group['body'], 'for' => $group['name']])
                        @endif
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        @else
            <p class="tw:m-0 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">No volunteers yet — add some under Volunteers.</p>
        @endif
    </x-tabs.panel>

    {{-- Overseers: status email per department --}}
    <x-tabs.panel id="overseer-pane" tab="overseer-tab">
        <p class="tw:mt-0 tw:mb-4 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">
            Expand a department to view the status email for its overseer(s).
        </p>

        @if ($overseerGroups)
            <x-accordion id="overseer-accordion">
                @foreach ($overseerGroups as $i => $group)
                    <x-accordion.item id="ov-{{ $i }}" :level="2">
                        <x-slot:title>{{ $group['name'] }}</x-slot:title>

                        @if ($group['recipients'])
                            <x-copy-field id="ov-{{ $i }}-to" label="To" :value="$group['recipients']" :button-label="'Copy recipients for '.$group['name']" class="tw:mb-4" />
                        @else
                            <x-copy-field id="ov-{{ $i }}-to" label="To" value="No overseer emails on file." copy="" :button-label="'No recipients to copy for '.$group['name']" disabled class="tw:mb-4" />
                        @endif

                        <x-copy-field id="ov-{{ $i }}-subject" label="Subject" :value="$group['subject']" :button-label="'Copy subject for '.$group['name']" class="tw:mb-4" />

                        @include('partials.email-body', ['body' => $group['body'], 'for' => $group['name']])
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        @else
            <p class="tw:m-0 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">No departments with volunteers yet.</p>
        @endif
    </x-tabs.panel>
</div>
@endsection
