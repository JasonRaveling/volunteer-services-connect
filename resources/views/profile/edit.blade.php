@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-1">Profile</h1>
    <p class="text-body-secondary">Update your name, email, and password.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="name" class="form-label">Name</label>
            <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user->name) }}" required>
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" id="email" name="email" class="form-control" value="{{ old('email', $user->email) }}" required>
        </div>

        <hr>
        <p class="text-body-secondary">Leave the password fields blank unless you want to change it.</p>

        <div class="mb-3">
            <label for="current_password" class="form-label">Current password</label>
            <input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password">
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <input type="password" id="password" name="password" class="form-control" autocomplete="new-password">
        </div>

        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Confirm new password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password">
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="{{ route('dashboard') }}" class="btn btn-link">Back to dashboard</a>
        </div>
    </form>
</div>
@endsection
