@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Volunteers</h1>
        <a href="{{ route('volunteers.create') }}" class="btn btn-primary">Add volunteer</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-5">
            <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name…">
        </div>
        <div class="col-sm-3">
            <select name="status" class="form-select">
                <option value="">All statuses</option>
                @foreach ($statuses as $key => $status)
                    <option value="{{ $key }}" @selected(request('status') === $key)>{{ $status['nicename'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-3">
            <select name="department" class="form-select">
                <option value="">All departments</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) request('department') === (string) $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-1">
            <button class="btn btn-outline-secondary w-100">Go</button>
        </div>
    </form>

    @if ($volunteers->isEmpty())
        <p class="text-body-secondary">No volunteers found.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Congregation</th>
                        <th>Departments</th>
                        <th>Status</th>
                        <th>Notes</th>
                        <th>Status updated</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($volunteers as $volunteer)
                        @php $status = $statuses[$volunteer->status] ?? null; @endphp
                        <tr>
                            <td>{{ $volunteer->full_name }}</td>
                            <td>{{ $volunteer->congregation?->name ?? '—' }}</td>
                            <td>{{ $volunteer->departments->pluck('name')->implode(', ') ?: '—' }}</td>
                            <td>
                                <span class="badge rounded-pill text-bg-{{ $status['color_ui_variant'] ?? 'secondary' }}">
                                    @isset($status['ui_icon'])<x-icon :name="$status['ui_icon']" class="me-1" />@endisset{{ $status['nicename'] ?? $volunteer->status }}
                                </span>
                            </td>
                            <td>{{ $volunteer->notes_public }}</td>
                            <td>{{ $volunteer->status_updated_at?->timezone($timezone)?->format($dateFormat) ?? '—' }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('volunteers.edit', $volunteer) }}" class="btn btn-sm btn-outline-secondary btn-icon" aria-label="Edit {{ $volunteer->full_name }}"><x-icon name="edit" /></a>
                                <form method="POST" action="{{ route('volunteers.destroy', $volunteer) }}" class="d-inline" data-confirm="Delete {{ $volunteer->full_name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger btn-icon" aria-label="Delete {{ $volunteer->full_name }}"><x-icon name="delete" /></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $volunteers->links() }}
    @endif
</div>
@endsection
