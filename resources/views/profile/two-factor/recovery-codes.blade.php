@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">{{ $regenerated ? 'Save your new recovery codes' : 'Save your recovery codes' }}</h1>

    <div class="card">
        <div class="card-body">
            <p>
                If you lose your phone or security key, you can sign in with one of these codes.
                Each code works once. Keep them somewhere safe, such as your password manager or a printed copy.
                <strong>This is the only time we'll show them.</strong>
            </p>

            <ol id="recovery-codes" role="list" class="list-unstyled font-monospace fs-5 row row-cols-1 row-cols-sm-2 g-1 mb-3"
                data-file-name="vs-connect-recovery-codes.txt"
                data-file-header="{{ $issuer }} recovery codes for {{ $user->email }}, created {{ now()->format('j M Y') }}">
                @foreach ($codes as $code)
                    <li class="col">{{ $code }}</li>
                @endforeach
            </ol>

            <div class="d-flex flex-wrap gap-2 mb-2" data-js-only hidden>
                <button type="button" class="btn btn-outline-secondary" data-recovery-download="recovery-codes"
                        data-copy-status="recovery-status">Download as text file</button>
                <button type="button" class="btn btn-outline-secondary" data-copy-list="recovery-codes"
                        data-copy-done="Recovery codes copied." data-copy-status="recovery-status">Copy all</button>
                <button type="button" class="btn btn-outline-secondary" data-recovery-print="recovery-codes"
                        data-copy-status="recovery-status">Print</button>
            </div>
            <div id="recovery-status" role="status" class="small mb-3"></div>

            <a href="{{ route('profile.edit') }}" class="btn btn-primary">I've saved my codes</a>
        </div>
    </div>
</div>
@endsection
