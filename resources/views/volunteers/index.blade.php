@extends('layouts.app')

@php
    $filtered = filled(request('q')) || filled(request('status')) || filled(request('department'));
@endphp

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Volunteers</h1>
        <x-button variant="primary" :href="route('volunteers.create')"><x-icon name="add-inline" class="size-4" />Add volunteer</x-button>
    </div>

    {{-- A-10: every filter has a visible label. role=search names the landmark. --}}
    <form method="GET" role="search" aria-label="Filter volunteers"
        class="mb-6 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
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

        <div class="flex flex-wrap items-center gap-2">
            <x-button type="submit">Filter</x-button>
            @if ($filtered)
                <x-button variant="link" :href="route('volunteers.index')">Clear filters</x-button>
            @endif
        </div>
    </form>

    @if ($volunteers->isEmpty())
        <p class="text-gray-600 dark:text-gray-400">No volunteers found.</p>
    @else
        <x-table caption="Volunteers" id="volunteers-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Congregation</x-table.th>
                <x-table.th>Departments</x-table.th>
                <x-table.th>Status</x-table.th>
                <x-table.th>Notes</x-table.th>
                <x-table.th>Status updated</x-table.th>
                <x-table.th class="text-right"><span class="sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($volunteers as $volunteer)
                @php $status = $statuses[$volunteer->status] ?? null; @endphp
                <x-table.row>
                    <x-table.th scope="row">{{ $volunteer->full_name }}</x-table.th>
                    <x-table.td>{{ $volunteer->congregation?->name ?? '—' }}</x-table.td>
                    <x-table.td :nowrap="false" class="min-w-40">{{ $volunteer->departments->pluck('name')->implode(', ') ?: '—' }}</x-table.td>
                    <x-table.td>
                        <x-badge :variant="$status['badge_variant'] ?? 'neutral'" :icon="$status['ui_icon'] ?? null">{{ $status['nicename'] ?? $volunteer->status }}</x-badge>
                    </x-table.td>
                    <x-table.td :nowrap="false" class="min-w-48">{{ $volunteer->notes_public }}</x-table.td>
                    @php $updated = $volunteer->status_updated_at?->timezone($timezone); @endphp
                    <x-table.td>@if ($updated)<time datetime="{{ $updated->format('Y-m-d') }}">{{ $updated->format($dateFormat) }}</time>@else—@endif</x-table.td>
                    <x-table.td actions>
                        <div class="inline-flex gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$volunteer->full_name" :href="route('volunteers.edit', $volunteer)" />
                            <form method="POST" action="{{ route('volunteers.destroy', $volunteer) }}" class="m-0" data-confirm="Delete {{ $volunteer->full_name }}?">
                                @csrf
                                @method('DELETE')
                                <x-icon-button icon="delete" variant="danger" type="submit" :label="'Delete '.$volunteer->full_name" />
                            </form>
                        </div>
                    </x-table.td>
                </x-table.row>
            @endforeach
        </x-table>

        <div class="mt-6">
            {{ $volunteers->links() }}
        </div>
    @endif
</div>
@endsection
