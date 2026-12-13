@php
    $congregation = $congregation ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
@endphp

@if ($congregation)
    @include('partials.edit-lock', ['lockable' => $congregation, 'lockRoutePrefix' => 'congregations', 'readOnly' => $readOnly, 'lock' => $lock])
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<fieldset class="border-0 p-0 m-0" @disabled($readOnly)>
    <div class="mb-3">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $congregation?->name) }}" required>
    </div>

    <div class="mb-3">
        <label for="email" class="form-label">Email (optional)</label>
        <input type="email" id="email" name="email" class="form-control" value="{{ old('email', $congregation?->email) }}">
        <div class="form-text">Group email for contacting the congregation's body of elders.</div>
    </div>
</fieldset>

@unless ($readOnly)
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="{{ route('congregations.index') }}" class="btn btn-link">Cancel</a>
    </div>
@else
    <div class="mt-4">
        <a href="{{ route('congregations.index') }}" class="btn btn-secondary">Back to list</a>
    </div>
@endunless
