@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <h1 class="mt-0 mb-6 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Activity log</h1>

    @if ($activities->isEmpty())
        <p class="text-gray-600 dark:text-gray-400">No changes yet.</p>
    @else
        <x-table caption="Activity log" id="activity-table">
            <x-slot:head>
                <x-table.th>When</x-table.th>
                <x-table.th>Who</x-table.th>
                <x-table.th>Action</x-table.th>
                <x-table.th>Item</x-table.th>
                <x-table.th>Changes</x-table.th>
            </x-slot:head>

            @foreach ($activities as $activity)
                <x-table.row>
                    <x-table.td>{{ $activity['when'] }}</x-table.td>
                    <x-table.td>{{ $activity['who'] }}</x-table.td>
                    <x-table.td>{{ $activity['action'] }}</x-table.td>
                    <x-table.td :nowrap="false" class="min-w-48">
                        <x-badge>{{ $activity['type'] }}</x-badge>
                        <span class="text-gray-900 dark:text-gray-100">{{ $activity['label'] }}</span>
                    </x-table.td>
                    <x-table.td :nowrap="false" class="min-w-64">
                        @forelse ($activity['changes'] as $change)
                            <div>
                                <span class="font-medium text-gray-900 dark:text-gray-100">{{ $change['field'] }}:</span>
                                @if (! is_null($change['from']))
                                    <span class="sr-only">from </span><del>{{ $change['from'] }}</del>
                                    <x-icon name="changed-to" class="size-4 align-[-0.125em]" /><span class="sr-only"> changed to</span>
                                @endif
                                {{ $change['to'] }}
                            </div>
                        @empty
                            —
                        @endforelse
                    </x-table.td>
                </x-table.row>
            @endforeach
        </x-table>

        <div class="mt-6">
            {{ $activities->links() }}
        </div>
    @endif
</div>
@endsection
