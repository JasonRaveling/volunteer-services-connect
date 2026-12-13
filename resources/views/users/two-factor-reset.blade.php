@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Reset two-factor sign-in for {{ $user->name }}</h1>

    <div class="card">
        <div class="card-body">
            <p>
                Their authenticator app, security keys and recovery codes will be removed and they'll be
                signed out everywhere. They can then sign in with just their password and set it up again.
            </p>
            <p>Only do this if you're sure the request really comes from {{ $user->name }}: for example, check with them in person or by phone.</p>

            <form method="POST" action="{{ route('users.two-factor.destroy', $user) }}">
                @csrf
                @method('DELETE')
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-danger">Reset two-factor sign-in</button>
                    <a href="{{ route('users.edit', $user) }}" class="btn btn-link">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
