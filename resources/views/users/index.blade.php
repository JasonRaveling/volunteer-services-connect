@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Users</h1>
        <a href="{{ route('users.create') }}" class="btn btn-primary">Add user</a>
    </div>

    @include('partials.two-factor-prompt')

    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Two-factor</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>
                            {{ $user->name }}
                            @if ($user->id === auth()->id())
                                <span class="badge text-bg-secondary">You</span>
                            @endif
                        </td>
                        <td>{{ $user->email }}</td>
                        <td>
                            @if ($user->is_admin)
                                <span class="badge text-bg-primary">Admin</span>
                            @else
                                <span class="text-body-secondary">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($user->hasTwoFactorEnabled())
                                <span class="badge text-bg-success">On</span>
                            @else
                                <span class="text-body-secondary">Off</span>
                                @if ($user->is_admin)
                                    <span class="visually-hidden"> (recommended for admins)</span>
                                @endif
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-outline-secondary btn-icon" aria-label="Edit {{ $user->name }}"><x-icon name="edit" /></a>
                            @unless ($user->id === auth()->id())
                                <form method="POST" action="{{ route('users.destroy', $user) }}" class="d-inline" data-confirm="Delete {{ $user->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger btn-icon" aria-label="Delete {{ $user->name }}"><x-icon name="delete" /></button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
