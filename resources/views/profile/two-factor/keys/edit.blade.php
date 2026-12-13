@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Rename security key</h1>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('profile.two-factor.keys.update', $key->id) }}">
                @csrf
                @method('PATCH')
                @php $nameError = $errors->has('name'); @endphp
                <div class="mb-3">
                    <label for="name" class="form-label">Name for this key</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $key->alias) }}" maxlength="{{ \App\Support\SecurityKeys::NAME_MAX }}"
                           autocomplete="off" class="form-control @if ($nameError) is-invalid @endif" autofocus
                           aria-describedby="name-hint{{ $nameError ? ' name-error' : '' }}" @if ($nameError) aria-invalid="true" @endif>
                    <div id="name-hint" class="form-text">So you can tell your keys apart, for example 'Blue YubiKey' or 'Work laptop'.</div>
                    @error('name')<div id="name-error" class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <a href="{{ route('profile.edit') }}" class="btn btn-link">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
