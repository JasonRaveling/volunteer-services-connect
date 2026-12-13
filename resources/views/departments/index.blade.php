@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Departments</h1>
        <a href="{{ route('departments.create') }}" class="btn btn-primary">Add department</a>
    </div>

    @if ($departments->isEmpty())
        <p class="text-body-secondary">No departments yet.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Overseer(s)</th>
                        <th>Volunteers</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td>{{ $department->name }}</td>
                            <td>
                                @forelse ($department->overseers as $overseer)
                                    {{ $overseer->name }}@if ($overseer->email) ({{ $overseer->email }})@endif{{ ! $loop->last ? ',' : '' }}
                                @empty
                                    <span class="text-danger">None</span>
                                @endforelse
                            </td>
                            <td>{{ $department->volunteers_count }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('departments.edit', $department) }}" class="btn btn-sm btn-outline-secondary btn-icon" aria-label="Edit {{ $department->name }}"><x-icon name="edit" /></a>
                                <form method="POST" action="{{ route('departments.destroy', $department) }}" class="d-inline" data-confirm="Delete {{ $department->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger btn-icon" aria-label="Delete {{ $department->name }}"><x-icon name="delete" /></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
