@php
    $department = $department ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
    $overseerRows = old('overseers', $department?->overseers->map(fn ($o) => ['name' => $o->name, 'email' => $o->email])->all() ?? []);
    if (empty($overseerRows)) {
        $overseerRows = [['name' => '', 'email' => '']]; // always show at least one row
    }
@endphp

@if ($department)
    @include('partials.edit-lock', ['lockable' => $department, 'lockRoutePrefix' => 'departments', 'readOnly' => $readOnly, 'lock' => $lock])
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
        <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $department?->name) }}" required>
    </div>

    <div class="mb-3">
        <label class="form-label">Overseer(s) <span class="text-danger">*</span></label>
        <div id="overseers" data-next-index="{{ count($overseerRows) }}">
            @foreach ($overseerRows as $i => $row)
                <div class="row g-2 mb-2 overseer-row">
                    <div class="col-md-5">
                        <input type="text" name="overseers[{{ $i }}][name]" class="form-control" placeholder="Name" value="{{ $row['name'] ?? '' }}">
                    </div>
                    <div class="col-md-5">
                        <input type="email" name="overseers[{{ $i }}][email]" class="form-control" placeholder="Email (optional)" value="{{ $row['email'] ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-danger w-100" data-remove-overseer>Remove</button>
                    </div>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-add-overseer><x-icon name="add-inline" class="me-1" />Add overseer</button>
        <div class="form-text">At least one overseer is required.</div>
    </div>
</fieldset>

@unless ($readOnly)
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="{{ route('departments.index') }}" class="btn btn-link">Cancel</a>
    </div>
@else
    <div class="mt-4">
        <a href="{{ route('departments.index') }}" class="btn btn-secondary">Back to list</a>
    </div>
@endunless

<template id="overseer-row-template">
    <div class="row g-2 mb-2 overseer-row">
        <div class="col-md-5">
            <input type="text" name="overseers[__INDEX__][name]" class="form-control" placeholder="Name">
        </div>
        <div class="col-md-5">
            <input type="email" name="overseers[__INDEX__][email]" class="form-control" placeholder="Email (optional)">
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-outline-danger w-100" data-remove-overseer>Remove</button>
        </div>
    </div>
</template>
