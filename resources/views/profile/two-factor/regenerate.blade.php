@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Create new recovery codes</h1>

    <div class="card">
        <div class="card-body">
            @php $left = auth()->user()->unusedRecoveryCodeCount(); @endphp
            <p>You have {{ $left }} unused recovery {{ Str::plural('code', $left) }} now.</p>
            <p>You'll get 10 new recovery codes. Your old codes will stop working straight away, so save the new ones before you leave the next page.</p>

            <form method="POST" action="{{ route('profile.two-factor.regenerate') }}">
                @csrf
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Create new recovery codes</button>
                    <a href="{{ route('profile.edit') }}" class="btn btn-link">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
