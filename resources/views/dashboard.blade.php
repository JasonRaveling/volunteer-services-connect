@extends('layouts.app')

@if ($assignedToMe)
    @section('title', 'Emails: assigned to me')
@endif

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <h1 class="mt-0 mb-6 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Emails</h1>

    @include('partials.two-factor-prompt')

    @if (session()->has('recovery_codes_left'))
        @php $left = (int) session('recovery_codes_left'); @endphp
        <x-alert type="warning" class="mb-6">
            You signed in with a recovery code. You have {{ $left }} left.
            If you've lost your phone or key, set up two-factor sign-in again from your
            <a href="{{ route('profile.edit') }}#tfa-heading" class="font-medium text-current underline underline-offset-2">profile</a>.
        </x-alert>
    @endif

    <x-tabs label="Email type">
        <x-tabs.tab id="boe-tab" panel="boe-pane" :selected="! $openDepartments">Bodies of Elders</x-tabs.tab>
        <x-tabs.tab id="overseer-tab" panel="overseer-pane" :selected="$openDepartments">Departments</x-tabs.tab>
    </x-tabs>

    {{-- Bodies of Elders: approval request per congregation --}}
    <x-tabs.panel id="boe-pane" tab="boe-tab" :selected="! $openDepartments">
        <p class="mt-0 mb-4 text-base/7 text-gray-600 dark:text-gray-400">
            Expand a congregation to view the email requesting approval of its volunteers, then copy the text into an email.
        </p>

        {{-- "Assigned to me" filter (T-089 §2): server-side links, kept only in the URL. The
             #congregation-filter fragment brings keyboard users back to this spot after the load. --}}
        @if ($totalCount > 0)
            <div id="congregation-filter" class="mb-4">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span id="congregation-filter-label" class="text-sm/6 font-medium text-gray-900 dark:text-gray-100">Show</span>
                    <div role="group" aria-labelledby="congregation-filter-label" class="flex flex-wrap gap-2">
                        <x-button :href="route('dashboard').'#congregation-filter'" :variant="$assignedToMe ? 'secondary' : 'primary'" :aria-current="$assignedToMe ? null : 'page'">
                            @unless ($assignedToMe)<x-icon name="selected" class="size-4" />@endunless All congregations
                        </x-button>
                        <x-button :href="route('dashboard', ['assigned' => 'me']).'#congregation-filter'" :variant="$assignedToMe ? 'primary' : 'secondary'" :aria-current="$assignedToMe ? 'page' : null">
                            @if ($assignedToMe)<x-icon name="selected" class="size-4" />@endif Assigned to me
                        </x-button>
                    </div>
                </div>
                @if ($assignedToMe && $shownCount > 0)
                    <p id="congregation-filter-count" class="m-0 mt-2 text-sm/6 text-gray-600 dark:text-gray-400">Showing {{ $shownCount }} of {{ $totalCount }} {{ \Illuminate\Support\Str::plural('congregation', $totalCount) }}.</p>
                @endif
            </div>
        @endif

        @if ($boeGroups)
            <x-accordion id="boe-accordion">
                @foreach ($boeGroups as $i => $group)
                    @php
                        $isOpen = $open !== null && $group['key'] === $open;
                        // After a failed no-JS save the date field takes focus instead of the button.
                        $fieldFocus = $isOpen && ! $group['unknown'] && $errors->getBag(\App\Http\Controllers\ContactController::errorBag($group['congregation']))->any();
                    @endphp
                    <x-accordion.item id="boe-{{ $i }}" :level="2" :open="$isOpen" :autofocus="$isOpen && ! $fieldFocus">
                        <x-slot:title>
                            @if ($group['unknown'])
                                {{ $group['name'] }}
                                <x-badge variant="warning">Assign congregations ({{ count($group['volunteers']) }})</x-badge>
                            @else
                                {{-- The button reads "St Mark's, assigned to Jason". The comma stays inline (clipped,
                                     not sr-only): an absolutely positioned sr-only span gets a space before it in the
                                     accessible name ("St Mark's , assigned…"). --}}
                                <span>{{ $group['name'] }}<span class="whitespace-nowrap [clip-path:inset(50%)]">,</span></span>
                                @if ($group['assignee'] !== null)
                                    <x-badge variant="neutral"><span class="sr-only">assigned to </span><x-icon name="assignee" class="size-3" />{{ $group['assignee'] }}</x-badge>
                                @else
                                    <x-badge variant="neutral">Not assigned</x-badge>
                                @endif
                            @endif
                        </x-slot:title>

                        @if ($group['unknown'])
                            @include('partials.unknown-congregation', ['volunteers' => $group['volunteers']])
                        @else
                            @include('partials.contact-form', ['contactable' => $group['congregation'], 'prefix' => 'boe-'.$i])

                            @if ($group['email'])
                                <x-copy-field id="boe-{{ $i }}-to" label="To" :value="$group['email']" :button-label="'Copy email address for '.$group['name']" addon-class="sm:min-w-32" class="mb-4" />
                            @else
                                <x-copy-field id="boe-{{ $i }}-to" label="To" value="No email on file for this congregation." copy="" :button-label="'No email to copy for '.$group['name']" disabled addon-class="sm:min-w-32" class="mb-4" />
                            @endif

                            <x-copy-field id="boe-{{ $i }}-subject" label="Subject" :value="$group['subject']" :button-label="'Copy subject for '.$group['name']" addon-class="sm:min-w-32" class="mb-4" />

                            @include('partials.email-body', ['body' => $group['body'], 'for' => $group['name']])
                        @endif
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        @endif

        @if ($assignedToMe && $totalCount > 0 && $shownCount === 0)
            <p class="m-0 {{ $boeGroups ? 'mt-4' : '' }} text-base/7 text-gray-600 dark:text-gray-400">
                @if ($hasAssigned)
                    None of the congregations assigned to you have volunteers yet, so there are no emails to send.
                @else
                    No congregations are assigned to you. To take one on, choose your name under "Assigned to" when editing it on the <x-link :href="route('congregations.index')">Congregations</x-link> page.
                @endif
            </p>
        @elseif (! $boeGroups)
            <p class="m-0 text-base/7 text-gray-600 dark:text-gray-400">No volunteers yet — add some under Volunteers.</p>
        @endif
    </x-tabs.panel>

    {{-- Overseers: status email per department --}}
    <x-tabs.panel id="overseer-pane" tab="overseer-tab" :selected="$openDepartments">
        <p class="mt-0 mb-4 text-base/7 text-gray-600 dark:text-gray-400">
            Expand a department to view the status email for its overseer(s).
        </p>

        @if ($overseerGroups)
            <x-accordion id="overseer-accordion">
                @foreach ($overseerGroups as $i => $group)
                    @php
                        $isOpen = $open !== null && $group['key'] === $open;
                        $fieldFocus = $isOpen && $errors->getBag(\App\Http\Controllers\ContactController::errorBag($group['department']))->any();
                    @endphp
                    <x-accordion.item id="ov-{{ $i }}" :level="2" :open="$isOpen" :autofocus="$isOpen && ! $fieldFocus">
                        <x-slot:title>{{ $group['name'] }}</x-slot:title>

                        @include('partials.contact-form', ['contactable' => $group['department'], 'prefix' => 'ov-'.$i])

                        @if ($group['recipients'])
                            <x-copy-field id="ov-{{ $i }}-to" label="To" :value="$group['recipients']" :button-label="'Copy recipients for '.$group['name']" addon-class="sm:min-w-32" class="mb-4" />
                        @else
                            <x-copy-field id="ov-{{ $i }}-to" label="To" value="No overseer emails on file." copy="" :button-label="'No recipients to copy for '.$group['name']" disabled addon-class="sm:min-w-32" class="mb-4" />
                        @endif

                        <x-copy-field id="ov-{{ $i }}-subject" label="Subject" :value="$group['subject']" :button-label="'Copy subject for '.$group['name']" addon-class="sm:min-w-32" class="mb-4" />

                        @include('partials.email-body', ['body' => $group['body'], 'for' => $group['name']])
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        @else
            <p class="m-0 text-base/7 text-gray-600 dark:text-gray-400">No departments with volunteers yet.</p>
        @endif
    </x-tabs.panel>
</div>
@endsection
