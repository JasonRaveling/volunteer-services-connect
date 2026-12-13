@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Activity log</h1>

    @if ($activities->isEmpty())
        <p class="text-body-secondary">No changes yet.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>Action</th>
                        <th>Item</th>
                        <th>Changes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($activities as $activity)
                        <tr>
                            <td class="text-nowrap">{{ $activity['when'] }}</td>
                            <td>{{ $activity['who'] }}</td>
                            <td>{{ $activity['action'] }}</td>
                            <td>
                                <span class="badge text-bg-secondary">{{ $activity['type'] }}</span>
                                {{ $activity['label'] }}
                            </td>
                            <td class="small">
                                @forelse ($activity['changes'] as $change)
                                    <div>
                                        <span class="text-body-secondary">{{ $change['field'] }}:</span>
                                        @if (! is_null($change['from']))
                                            <span class="visually-hidden">from </span><del class="text-body-secondary">{{ $change['from'] }}</del>
                                            <x-icon name="changed-to" /><span class="visually-hidden"> changed to</span>
                                        @endif
                                        {{ $change['to'] }}
                                    </div>
                                @empty
                                    <span class="text-body-secondary">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $activities->links() }}
    @endif
</div>
@endsection
