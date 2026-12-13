@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:mt-0 tw:mb-6 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Activity log</h1>

    @if ($activities->isEmpty())
        <p class="tw:text-gray-600 tw:dark:text-gray-400">No changes yet.</p>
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
                    <x-table.td :nowrap="false" class="tw:min-w-48">
                        <x-badge>{{ $activity['type'] }}</x-badge>
                        <span class="tw:text-gray-900 tw:dark:text-gray-100">{{ $activity['label'] }}</span>
                    </x-table.td>
                    <x-table.td :nowrap="false" class="tw:min-w-64">
                        @forelse ($activity['changes'] as $change)
                            <div>
                                <span class="tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">{{ $change['field'] }}:</span>
                                @if (! is_null($change['from']))
                                    <span class="tw:sr-only">from </span><del>{{ $change['from'] }}</del>
                                    <x-icon name="changed-to" class="tw:size-4 tw:align-[-0.125em]" /><span class="tw:sr-only"> changed to</span>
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

        <div class="tw:mt-6">
            {{ $activities->links('pagination::tailwind') }}
        </div>
    @endif
</div>
@endsection
