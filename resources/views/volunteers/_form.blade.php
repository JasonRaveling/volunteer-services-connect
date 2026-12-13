@php
    $volunteer = $volunteer ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
    $selectedDepartments = collect(old('departments', $volunteer?->departments->pluck('id')->all() ?? []))
        ->map(fn ($id) => (string) $id);
@endphp

@if ($volunteer)
    @include('partials.edit-lock', ['lockable' => $volunteer, 'lockRoutePrefix' => 'volunteers', 'readOnly' => $readOnly, 'lock' => $lock])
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

@if (session('duplicate_volunteer_id'))
    @php $dupCongregation = old('congregation_id') ? $congregations->firstWhere('id', old('congregation_id')) : null; @endphp
    <div class="alert alert-warning">
        <p class="mb-2">
            A volunteer named <strong>{{ old('first_name') }} {{ old('last_name') }}</strong>
            already exists{{ $dupCongregation ? ' in '.$dupCongregation->name : ' with no congregation' }}.
            Is this a different person?
        </p>
        <a href="{{ route('volunteers.edit', session('duplicate_volunteer_id')) }}" class="btn btn-sm btn-outline-secondary">Edit the existing volunteer</a>
        <button type="submit" name="allow_duplicate" value="1" class="btn btn-sm btn-warning">Save anyway</button>
    </div>
@endif

<fieldset class="border-0 p-0 m-0" @disabled($readOnly)>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="first_name" class="form-label">First name</label>
            <input type="text" id="first_name" name="first_name" class="form-control" value="{{ old('first_name', $volunteer?->first_name) }}" required>
        </div>
        <div class="col-md-6">
            <label for="last_name" class="form-label">Last name</label>
            <input type="text" id="last_name" name="last_name" class="form-control" value="{{ old('last_name', $volunteer?->last_name) }}" required>
        </div>

        <div class="col-md-6">
            <label for="congregation_id" class="form-label">Congregation</label>
            <div class="input-group">
                <select id="congregation_id" name="congregation_id" class="form-select">
                    <option value="">— Unknown —</option>
                    @foreach ($congregations as $congregation)
                        <option value="{{ $congregation->id }}" @selected((string) old('congregation_id', $volunteer?->congregation_id) === (string) $congregation->id)>{{ $congregation->name }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="modal" data-bs-target="#congregation-quick-add" aria-label="Add a congregation"><x-icon name="add" /></button>
            </div>
        </div>

        <div class="col-md-6">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-select" required>
                @foreach ($statuses as $key => $status)
                    <option value="{{ $key }}" @selected(old('status', $volunteer?->status ?? 'waiting') === $key)>{{ $status['nicename'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-12">
            <label class="form-label">Departments <span class="text-danger">*</span></label>
            <div class="border rounded p-2" style="max-height: 12rem; overflow-y: auto;">
                @forelse ($departments as $department)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="departments[]" value="{{ $department->id }}" id="dept-{{ $department->id }}"
                            @checked($selectedDepartments->contains((string) $department->id))>
                        <label class="form-check-label" for="dept-{{ $department->id }}">{{ $department->name }}</label>
                    </div>
                @empty
                    <p class="text-body-secondary mb-0">No departments yet — add one under Department management.</p>
                @endforelse
            </div>
        </div>

        <div class="col-md-6">
            <label for="notes_public" class="form-label">Notes (public)</label>
            <textarea id="notes_public" name="notes_public" class="form-control" rows="3">{{ old('notes_public', $volunteer?->notes_public) }}</textarea>
            <div class="form-text">Shown in volunteer lists and generated emails.</div>
        </div>
        <div class="col-md-6">
            <label for="notes_internal" class="form-label">Notes (internal)</label>
            <textarea id="notes_internal" name="notes_internal" class="form-control" rows="3">{{ old('notes_internal', $volunteer?->notes_internal) }}</textarea>
            <div class="form-text">Only visible to managers — never shown publicly.</div>
        </div>
    </div>
</fieldset>

@unless ($readOnly)
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="{{ ($returnTo ?? null) ?: route('volunteers.index') }}" class="btn btn-link">Cancel</a>
    </div>
@else
    <div class="mt-4">
        @if ($returnTo ?? null)
            <a href="{{ $returnTo }}" class="btn btn-secondary">Back</a>
        @else
            <a href="{{ route('volunteers.index') }}" class="btn btn-secondary">Back to list</a>
        @endif
    </div>
@endunless

{{-- Inline quick-add congregation. Pushed to the end of <body> so it isn't inside the
     volunteer <form>: its own <form> means Enter adds the congregation instead of
     submitting the volunteer. Inputs have no name attr; the JS posts them as JSON. --}}
@push('modals')
<div class="modal fade" id="congregation-quick-add" tabindex="-1" aria-labelledby="congregation-quick-add-title" aria-hidden="true" data-url="{{ route('congregations.store') }}">
    <div class="modal-dialog">
        <form class="modal-content" data-quick-add-form novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="congregation-quick-add-title">Add a congregation</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 text-danger" id="quick-cong-error" role="alert" data-quick-add-error></div>
                <div class="mb-3">
                    <label class="form-label" for="quick-cong-name">Name</label>
                    <input type="text" id="quick-cong-name" class="form-control" aria-describedby="quick-cong-error">
                </div>
                <div class="mb-1">
                    <label class="form-label" for="quick-cong-email">Email (optional)</label>
                    <input type="email" id="quick-cong-email" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-quick-add-save>Add congregation</button>
            </div>
        </form>
    </div>
</div>
@endpush
