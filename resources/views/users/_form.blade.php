@php $user = $user ?? null; @endphp

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="mb-3">
    <label for="name" class="form-label">Name</label>
    <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user?->name) }}" required>
</div>

<div class="mb-3">
    <label for="email" class="form-label">Email</label>
    <input type="email" id="email" name="email" class="form-control" value="{{ old('email', $user?->email) }}" required>
</div>

<div class="mb-3">
    <label for="password" class="form-label">Password</label>
    <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" {{ $user ? '' : 'required' }}>
    @if ($user)
        <div class="form-text">Leave blank to keep the current password.</div>
    @endif
</div>

<div class="mb-3">
    <label for="password_confirmation" class="form-label">Confirm password</label>
    <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password">
</div>

<div class="form-check mb-3">
    <input type="checkbox" class="form-check-input" id="is_admin" name="is_admin" value="1" {{ old('is_admin', $user?->is_admin) ? 'checked' : '' }}>
    <label class="form-check-label" for="is_admin">Administrator</label>
    <div class="form-text">Administrators can manage users and settings.</div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Save</button>
    <a href="{{ route('users.index') }}" class="btn btn-link">Cancel</a>
</div>
