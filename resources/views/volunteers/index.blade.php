@extends('layouts.app')

@php
    $filtered = filled(request('q')) || filled(request('status')) || filled(request('department'));
    // config/ivs.php still holds Bootstrap variant names; <x-badge> accepts them.
@endphp

@section('content')
<div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">
        <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Volunteers</h1>
        <x-button variant="primary" :href="route('volunteers.create')"><x-icon name="add-inline" class="tw:size-4" />Add volunteer</x-button>
    </div>

    {{-- A-10: every filter has a visible label. role=search names the landmark. --}}
    <form method="GET" role="search" aria-label="Filter volunteers"
        class="tw:mb-6 tw:grid tw:items-end tw:gap-4 tw:sm:grid-cols-2 tw:lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
        <x-input type="search" name="q" label="Search by name" :value="request('q')" autocomplete="off" />

        <x-select name="status" label="Status">
            <option value="">All statuses</option>
            @foreach ($statuses as $key => $status)
                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $status['nicename'] }}</option>
            @endforeach
        </x-select>

        <x-select name="department" label="Department">
            <option value="">All departments</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected((string) request('department') === (string) $department->id)>{{ $department->name }}</option>
            @endforeach
        </x-select>

        <div class="tw:flex tw:flex-wrap tw:items-center tw:gap-2">
            <x-button type="submit">Filter</x-button>
            @if ($filtered)
                <x-button variant="link" :href="route('volunteers.index')">Clear filters</x-button>
            @endif
        </div>
    </form>

    @if ($volunteers->isEmpty())
        <p class="tw:text-gray-600 tw:dark:text-gray-400">No volunteers found.</p>
    @else
        <x-table caption="Volunteers" id="volunteers-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Congregation</x-table.th>
                <x-table.th>Departments</x-table.th>
                <x-table.th>Status</x-table.th>
                <x-table.th>Notes</x-table.th>
                <x-table.th>Status updated</x-table.th>
                <x-table.th class="tw:text-right"><span class="tw:sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($volunteers as $volunteer)
                @php $status = $statuses[$volunteer->status] ?? null; @endphp
                <x-table.row>
                    <x-table.th scope="row">{{ $volunteer->full_name }}</x-table.th>
                    <x-table.td>{{ $volunteer->congregation?->name ?? '—' }}</x-table.td>
                    <x-table.td :nowrap="false" class="tw:min-w-40">{{ $volunteer->departments->pluck('name')->implode(', ') ?: '—' }}</x-table.td>
                    <x-table.td>
                        <x-badge :variant="$status['color_ui_variant'] ?? 'neutral'" :icon="$status['ui_icon'] ?? null">{{ $status['nicename'] ?? $volunteer->status }}</x-badge>
                    </x-table.td>
                    <x-table.td :nowrap="false" class="tw:min-w-48">{{ $volunteer->notes_public }}</x-table.td>
                    <x-table.td>{{ $volunteer->status_updated_at?->timezone($timezone)?->format($dateFormat) ?? '—' }}</x-table.td>
                    <x-table.td actions>
                        <div class="tw:inline-flex tw:gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$volunteer->full_name" :href="route('volunteers.edit', $volunteer)" />
                            <form method="POST" action="{{ route('volunteers.destroy', $volunteer) }}" class="tw:m-0" data-confirm="Delete {{ $volunteer->full_name }}?">
                                @csrf
                                @method('DELETE')
                                <x-icon-button icon="delete" variant="danger" type="submit" :label="'Delete '.$volunteer->full_name" />
                            </form>
                        </div>
                    </x-table.td>
                </x-table.row>
            @endforeach
        </x-table>

        <div class="tw:mt-6">
            {{ $volunteers->links('pagination::tailwind') }}
        </div>
    @endif
</div>
@endsection
