@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.two-factor-required-notice')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-2">Confirm your password</h1>
                    <p>For your security, enter your password to continue. We won't ask again for 15 minutes.</p>

                    <form method="POST" action="{{ route('password.confirm') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input id="password" type="password" name="password" required autocomplete="current-password" autofocus
                                   class="form-control @error('password') is-invalid @enderror"
                                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                            @error('password')
                                <div id="password-error" class="invalid-feedback">That password is incorrect. Try again, or use Forgot your password.</div>
                            @enderror
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">Continue</button>
                            <a class="btn btn-link" href="{{ route('profile.edit') }}">Cancel</a>
                            @if (Route::has('password.request'))
                                <a class="btn btn-link" href="{{ route('password.request') }}">Forgot your password?</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
