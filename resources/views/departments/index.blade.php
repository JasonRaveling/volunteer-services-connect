@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">
        <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Departments</h1>
        <x-button variant="primary" :href="route('departments.create')"><x-icon name="add-inline" class="tw:size-4" />Add department</x-button>
    </div>

    @if ($departments->isEmpty())
        <p class="tw:text-gray-600 tw:dark:text-gray-400">No departments yet.</p>
    @else
        <x-table caption="Departments" id="departments-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Overseer(s)</x-table.th>
                <x-table.th>Volunteers</x-table.th>
                <x-table.th class="tw:text-right"><span class="tw:sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($departments as $department)
                <x-table.row>
                    <x-table.th scope="row">{{ $department->name }}</x-table.th>
                    <x-table.td :nowrap="false" class="tw:min-w-48">
                        @forelse ($department->overseers as $overseer)
                            {{ $overseer->name }}@if ($overseer->email) ({{ $overseer->email }})@endif{{ ! $loop->last ? ',' : '' }}
                        @empty
                            <x-badge variant="danger">None</x-badge>
                        @endforelse
                    </x-table.td>
                    <x-table.td>{{ $department->volunteers_count }}</x-table.td>
                    <x-table.td actions>
                        <div class="tw:inline-flex tw:gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$department->name" :href="route('departments.edit', $department)" />
                            <form method="POST" action="{{ route('departments.destroy', $department) }}" class="tw:m-0" data-confirm="Delete {{ $department->name }}?">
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
