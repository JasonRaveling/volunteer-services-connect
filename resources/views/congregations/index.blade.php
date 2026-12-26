@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Congregations</h1>
        <x-button variant="primary" :href="route('congregations.create')"><x-icon name="add-inline" class="size-4" />Add congregation</x-button>
    </div>

    @if ($congregations->isEmpty())
        <p class="text-gray-600 dark:text-gray-400">No congregations yet.</p>
    @else
        <x-table caption="Congregations" id="congregations-table">
            <x-slot:head>
                <x-table.th>Name</x-table.th>
                <x-table.th>Email</x-table.th>
                <x-table.th>Assigned to</x-table.th>
                <x-table.th>Last contacted</x-table.th>
                <x-table.th>Volunteers</x-table.th>
                <x-table.th class="text-right"><span class="sr-only">Actions</span></x-table.th>
            </x-slot:head>

            @foreach ($congregations as $congregation)
                <x-table.row>
                    <x-table.th scope="row"><x-link :href="route('congregations.show', $congregation)">{{ $congregation->name }}</x-link></x-table.th>
                    <x-table.td>{{ $congregation->email ?: '—' }}</x-table.td>
                    <x-table.td>
                        @if ($congregation->assignedUser)
                            {{ $congregation->assignedUser->name }}
                        @else
                            <span class="text-gray-600 dark:text-gray-400">Not assigned</span>
                        @endif
                    </x-table.td>
                    @include('partials.contact-last-cell', ['contactable' => $congregation])
                    <x-table.td>{{ $congregation->volunteers_count }}</x-table.td>
                    <x-table.td actions>
                        <div class="inline-flex gap-1">
                            <x-icon-button icon="edit" :label="'Edit '.$congregation->name" :href="route('congregations.edit', $congregation)" />
                            <form method="POST" action="{{ route('congregations.destroy', $congregation) }}" class="m-0" data-confirm="Delete {{ $congregation->name }}? Affected volunteers keep their data but lose this congregation.">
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
