@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-1">Profile</h1>
    <p class="text-body-secondary">Update your name, email, password and sign-in security.</p>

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
            <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" required
                   @error('email') aria-describedby="email-error" aria-invalid="true" @enderror>
            @error('email')
                <div id="email-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <hr>
        <p class="text-body-secondary">Leave the new password fields blank to keep your current password.</p>

        <div class="mb-3">
            <label for="current_password" class="form-label">Current password</label>
            <input type="password" id="current_password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password"
                   aria-describedby="current_password-hint{{ $errors->has('current_password') ? ' current_password-error' : '' }}"
                   @error('current_password') aria-invalid="true" @enderror>
            <div id="current_password-hint" class="form-text">Needed to change your email or your password.</div>
            @error('current_password')
                <div id="current_password-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password"
                   aria-describedby="password-hint{{ $errors->has('password') ? ' password-error' : '' }}"
                   @error('password') aria-invalid="true" @enderror>
            <div id="password-hint" class="form-text">At least 8 characters. Changing it signs you out on your other devices.</div>
            @error('password')
                <div id="password-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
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

    @include('profile.two-factor._section')
</div>
@endsection
