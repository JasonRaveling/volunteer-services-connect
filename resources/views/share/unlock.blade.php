@extends('layouts.public')

@section('title', 'Enter passphrase')

@section('content')
    <h1 class="h4 mb-1">Enter passphrase</h1>
    <p class="text-body-secondary">This shared page is protected.</p>

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first('passphrase') }}</div>
    @endif

    <form method="POST" action="{{ route('share.unlock', $token) }}" style="max-width: 24rem;">
        @csrf
        <div class="mb-3">
            <label for="passphrase" class="form-label">Passphrase</label>
            <input type="password" id="passphrase" name="passphrase" class="form-control" autofocus required>
        </div>
        <button type="submit" class="btn btn-primary">View</button>
    </form>
@endsection
