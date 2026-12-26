@extends('layouts.public')

@section('title', $department->name.' – Volunteer status')
@section('wide', '1')

@section('content')
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $department->name }} volunteer status</h1>

    @if ($volunteerRows->isNotEmpty())
        {{-- Two views of the same volunteers (T-095): a table (default, and the only view without
             JS) and the grouped list. share-view.js unhides the toggle and remembers the choice. --}}
        <section aria-labelledby="volunteers-heading" class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="volunteers-heading" class="m-0 text-lg font-semibold text-gray-900 dark:text-white">Volunteers ({{ $volunteerRows->count() }})</h2>
                @php
                    // 32px targets. Pressed = fill + a real 1px border (not a ring shadow, which forced
                    // colours drop), so the state isn't hue alone; in forced colours the border is
                    // Highlight on the pressed button and Canvas (invisible) on the other (T-047 pattern).
                    $toggle = 'inline-flex size-8 cursor-pointer items-center justify-center rounded-md border border-solid border-transparent bg-transparent text-gray-600 transition-colors motion-reduce:transition-none hover:bg-gray-100 hover:text-gray-900 aria-pressed:border-indigo-600 aria-pressed:bg-indigo-50 aria-pressed:text-indigo-700 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white dark:aria-pressed:border-indigo-400 dark:aria-pressed:bg-indigo-950 dark:aria-pressed:text-indigo-300 forced-colors:border-[Canvas] forced-colors:aria-pressed:border-[Highlight]';
                @endphp
                <div role="group" aria-label="Volunteer list format" class="flex items-center gap-1" data-share-view-toggle hidden>
                    <button type="button" class="{{ $toggle }}" data-view="table" aria-pressed="true" aria-label="Show as a table" title="Table"><x-icon name="view-table" class="size-5" /></button>
                    <button type="button" class="{{ $toggle }}" data-view="list" aria-pressed="false" aria-label="Show as a list" title="List"><x-icon name="view-list" class="size-5" /></button>
                </div>
            </div>

            {{-- Table view. Volunteers with no congregation get their own table under the
                 "More information needed" alert (same columns, "Unknown" in Congregation); the
                 main table has everyone else (T-099). Each table is named by its own (sr-only) caption. --}}
            @php
                [$unknownRows, $knownRows] = $volunteerRows->partition(fn (array $row) => $row['unknown']);
            @endphp
            <div class="mt-2 space-y-6" data-share-view-panel="table">
                @if ($unknownRows->isNotEmpty())
                    <div>
                        <x-alert type="warning" title="{{ config('ivs.unknown_congregation_section.heading') }}" class="mb-4"><span class="block max-w-2xl">{{ config('ivs.unknown_congregation_section.paragraph') }}</span></x-alert>
                        @include('share._volunteer-table', ['caption' => config('ivs.unknown_congregation_section.heading'), 'id' => 'volunteers-unknown', 'rows' => $unknownRows])
                    </div>
                @endif
                @if ($knownRows->isNotEmpty())
                    @include('share._volunteer-table', ['caption' => 'Volunteers', 'id' => 'volunteers', 'rows' => $knownRows])
                @endif
            </div>

            {{-- Follows the app theme (T-120): in dark mode app.css maps the generated list's inline
                 colours to light tints (display only; a copy keeps the originals, email-copy.js).
                 Forced colours keep a CanvasText edge. The generated list starts with a status heading whose inline style (kept for mail
                 clients) has a top margin; here only, an !important utility drops it so the top gap
                 matches the bottom (T-047). The HTML itself is unchanged. Capped at max-w-3xl so
                 its lines keep a readable length on the wide page (T-105 review). --}}
            <div class="email-text mt-2 max-w-3xl overflow-hidden rounded-lg bg-white p-4 text-gray-900 shadow-sm ring-1 ring-gray-200 sm:p-6 dark:bg-gray-900 dark:text-gray-100 dark:ring-gray-800 forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText] [&>:first-child]:mt-0!" data-share-view-panel="list" hidden>
                {!! $volunteerList !!}
            </div>
        </section>
    @else
        <p class="mt-6 mb-0 text-base/7 text-gray-600 dark:text-gray-400">No volunteers are currently listed for this department.</p>
    @endif
@endsection
