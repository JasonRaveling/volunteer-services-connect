@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Congregations</h1>
        <a href="{{ route('congregations.create') }}" class="btn btn-primary">Add congregation</a>
    </div>

    @if ($congregations->isEmpty())
        <p class="text-body-secondary">No congregations yet.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Volunteers</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($congregations as $congregation)
                        <tr>
                            <td>{{ $congregation->name }}</td>
                            <td>{{ $congregation->email ?: '—' }}</td>
                            <td>{{ $congregation->volunteers_count }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('congregations.edit', $congregation) }}" class="btn btn-sm btn-outline-secondary btn-icon" aria-label="Edit {{ $congregation->name }}"><x-icon name="edit" /></a>
                                <form method="POST" action="{{ route('congregations.destroy', $congregation) }}" class="d-inline" data-confirm="Delete {{ $congregation->name }}? Affected volunteers keep their data but lose this congregation.">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger btn-icon" aria-label="Delete {{ $congregation->name }}"><x-icon name="delete" /></button>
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
