@extends('layouts.public')

@section('title', $department->name.' – Volunteer status')

@section('content')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900">{{ $department->name }}</h1>
    <p class="mt-1 mb-1 text-base/7 text-gray-600">Volunteer status</p>
    @if ($overseerNames)
        <p class="m-0 text-base/7 text-gray-600">Overseer(s): {{ $overseerNames }}</p>
    @endif

    @if ($volunteerRows->isNotEmpty())
        {{-- Two views of the same volunteers (T-095): a table (default, and the only view without
             JS) and the grouped list. share-view.js unhides the toggle and remembers the choice. --}}
        <section aria-labelledby="volunteers-heading" class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="volunteers-heading" class="m-0 text-lg font-semibold text-gray-900">Volunteers ({{ $volunteerRows->count() }})</h2>
                @php
                    // 32px targets. Pressed = fill + a real 1px border (not a ring shadow, which forced
                    // colours drop), so the state isn't hue alone; in forced colours the border is
                    // Highlight on the pressed button and Canvas (invisible) on the other (T-047 pattern).
                    $toggle = 'inline-flex size-8 cursor-pointer items-center justify-center rounded-md border border-solid border-transparent bg-transparent text-gray-600 transition-colors motion-reduce:transition-none hover:bg-gray-100 hover:text-gray-900 aria-pressed:border-indigo-600 aria-pressed:bg-indigo-50 aria-pressed:text-indigo-700 forced-colors:border-[Canvas] forced-colors:aria-pressed:border-[Highlight]';
                @endphp
                <div role="group" aria-label="Volunteer list format" class="flex items-center gap-1" data-share-view-toggle hidden>
                    <button type="button" class="{{ $toggle }}" data-view="table" aria-pressed="true" aria-label="Show as a table" title="Table"><x-icon name="view-table" class="size-5" /></button>
                    <button type="button" class="{{ $toggle }}" data-view="list" aria-pressed="false" aria-label="Show as a list" title="List"><x-icon name="view-list" class="size-5" /></button>
                </div>
            </div>

            <div class="mt-2" data-share-view-panel="table">
                @if ($volunteerRows->contains('congregation', null))
                    <x-alert type="warning" title="{{ config('ivs.unknown_congregation_section.heading') }}" class="mb-4">{{ config('ivs.unknown_congregation_section.paragraph') }}</x-alert>
                @endif
                <x-table caption="Volunteers" id="volunteers">
                    <x-slot:head>
                        <x-table.th>Name</x-table.th>
                        <x-table.th>Congregation</x-table.th>
                        <x-table.th>Status</x-table.th>
                        <x-table.th>Status Updated</x-table.th>
                        <x-table.th>Notes</x-table.th>
                    </x-slot:head>
                    @foreach ($volunteerRows as $row)
                        <x-table.row>
                            <x-table.th scope="row">{{ $row['name'] }}</x-table.th>
                            {{-- Congregation wraps too (like Name and Notes): with it nowrap, long names
                                 push the table past the 720px content width on desktop. --}}
                            <x-table.td :nowrap="false">
                                @if ($row['congregation'] !== null)
                                    {{ $row['congregation'] }}
                                @else
                                    <x-badge variant="warning">Unknown</x-badge>
                                @endif
                            </x-table.td>
                            <x-table.td><x-badge :variant="$row['status']['badge_variant']" :icon="$row['status']['ui_icon']">{{ $row['status']['nicename'] }}</x-badge></x-table.td>
                            <x-table.td>
                                @if ($row['updated'] !== null)
                                    {{ $row['updated'] }}
                                @else
                                    <span aria-hidden="true">—</span><span class="sr-only">Not recorded</span>
                                @endif
                            </x-table.td>
                            <x-table.td :nowrap="false" class="min-w-48 max-w-sm">{{ $row['notes'] }}</x-table.td>
                        </x-table.row>
                    @endforeach
                </x-table>
            </div>

            {{-- A light island (data-theme="light"): fixed email-safe colours stay readable on a light surface.
                 The generated list starts with a status heading whose inline style (kept for mail
                 clients) has a top margin; here only, an !important utility drops it so the top gap
                 matches the bottom (T-047). The HTML itself is unchanged. --}}
            <div class="email-text mt-2 overflow-hidden rounded-lg bg-white p-4 text-gray-900 shadow-sm ring-1 ring-gray-200 sm:p-6 [&>:first-child]:mt-0!" data-theme="light" data-share-view-panel="list" hidden>
                {!! $volunteerList !!}
            </div>
        </section>
    @else
        <p class="mt-6 mb-0 text-base/7 text-gray-600">No volunteers are currently listed for this department.</p>
    @endif
@endsection
