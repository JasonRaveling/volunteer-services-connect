@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Departments</h1>
        <x-button variant="primary" :href="route('departments.create')"><x-icon name="add-inline" class="size-4" />Add department</x-button>
    </div>

    @if ($departments->isEmpty())
        <p class="text-gray-600 dark:text-gray-400">No departments yet.</p>
    @else
        <x-table caption="Departments" id="departments-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Overseer(s)</x-table.th>
                <x-table.th>Last contacted</x-table.th>
                <x-table.th>Volunteers</x-table.th>
                <x-table.th class="text-right"><span class="sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($departments as $department)
                <x-table.row>
                    <x-table.th scope="row"><x-link :href="route('departments.show', $department)">{{ $department->name }}</x-link></x-table.th>
                    <x-table.td :nowrap="false" class="min-w-48">
                        @forelse ($department->overseers as $overseer)
                            {{ $overseer->name }}@if ($overseer->email) ({{ $overseer->email }})@endif{{ ! $loop->last ? ',' : '' }}
                        @empty
                            <x-badge variant="danger">None</x-badge>
                        @endforelse
                    </x-table.td>
                    @include('partials.contact-last-cell', ['contactable' => $department])
                    <x-table.td>{{ $department->volunteers_count }}</x-table.td>
                    <x-table.td actions>
                        <div class="inline-flex gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$department->name" :href="route('departments.edit', $department)" />
                            <form method="POST" action="{{ route('departments.destroy', $department) }}" class="m-0" data-confirm="Delete {{ $department->name }}?">
                                @csrf
                                @method('DELETE')
                                <x-icon-button icon="delete" variant="danger" type="submit" :label="'Delete '.$department->name" />
                            </form>
                        </div>
                    </x-table.td>
                </x-table.row>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
