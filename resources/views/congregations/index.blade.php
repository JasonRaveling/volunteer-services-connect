@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">
        <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Congregations</h1>
        <x-button variant="primary" :href="route('congregations.create')"><x-icon name="add-inline" class="tw:size-4" />Add congregation</x-button>
    </div>

    @if ($congregations->isEmpty())
        <p class="tw:text-gray-600 tw:dark:text-gray-400">No congregations yet.</p>
    @else
        <x-table caption="Congregations" id="congregations-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Email</x-table.th>
                <x-table.th>Volunteers</x-table.th>
                <x-table.th class="tw:text-right"><span class="tw:sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($congregations as $congregation)
                <x-table.row>
                    <x-table.th scope="row">{{ $congregation->name }}</x-table.th>
                    <x-table.td>{{ $congregation->email ?: '—' }}</x-table.td>
                    <x-table.td>{{ $congregation->volunteers_count }}</x-table.td>
                    <x-table.td actions>
                        <div class="tw:inline-flex tw:gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$congregation->name" :href="route('congregations.edit', $congregation)" />
                            <form method="POST" action="{{ route('congregations.destroy', $congregation) }}" class="tw:m-0" data-confirm="Delete {{ $congregation->name }}? Affected volunteers keep their data but lose this congregation.">
                                @csrf
                                @method('DELETE')
                                <x-icon-button icon="delete" variant="danger" type="submit" :label="'Delete '.$congregation->name" />
                            </form>
                        </div>
                    </x-table.td>
                </x-table.row>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
