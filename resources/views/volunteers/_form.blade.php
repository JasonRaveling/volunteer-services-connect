@php
    $volunteer = $volunteer ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
    $selectedDepartments = collect(old('departments', $volunteer?->departments->pluck('id')->all() ?? []))
        ->map(fn ($id) => (string) $id);
    $departmentsError = $errors->first('departments') ?: $errors->first('departments.*');
    // The summary's "departments" link goes to the first checkbox (a fieldset can't take focus).
    $firstDepartmentId = $departments->first() ? 'dept-'.$departments->first()->id : 'departments';
@endphp

<div class="space-y-4">
    @if ($volunteer)
        @include('partials.edit-lock', ['lockable' => $volunteer, 'lockRoutePrefix' => 'volunteers', 'readOnly' => $readOnly, 'lock' => $lock])
    @endif

    <x-error-summary :fields="['departments' => $firstDepartmentId]" />

    @if (session('duplicate_volunteer_id'))
        @php $dupCongregation = old('congregation_id') ? $congregations->firstWhere('id', old('congregation_id')) : null; @endphp
        <x-alert type="warning" title="Possible duplicate">
            A volunteer named <strong>{{ old('first_name') }} {{ old('last_name') }}</strong>
            already exists{{ $dupCongregation ? ' in '.$dupCongregation->name : ' with no congregation' }}.
            Is this a different person?
            <x-slot:actions>
                <x-button size="sm" :href="route('volunteers.edit', session('duplicate_volunteer_id'))">Edit the existing volunteer</x-button>
                <x-button size="sm" variant="primary" type="submit" name="allow_duplicate" value="1">Save anyway</x-button>
            </x-slot:actions>
        </x-alert>
    @endif
</div>

<fieldset class="m-0 mt-6 min-w-0 border-0 p-0" @disabled($readOnly)>
    <legend class="sr-only">Volunteer details</legend>
    <div class="grid gap-6 sm:grid-cols-2">
        <x-input name="first_name" label="First name" :value="$volunteer?->first_name" required autocomplete="off" />
        <x-input name="last_name" label="Last name" :value="$volunteer?->last_name" required autocomplete="off" />

        <x-select name="congregation_id" label="Congregation">
            <option value="">— Unknown —</option>
            @foreach ($congregations as $congregation)
                <option value="{{ $congregation->id }}" @selected((string) old('congregation_id', $volunteer?->congregation_id) === (string) $congregation->id)>{{ $congregation->name }}</option>
            @endforeach
            <x-slot:after>
                {{-- Opens the quick-add <dialog> below (resources/js/dialog.js). Same boundary as
                     the select next to it (T-048 §4.20 copy-field button). --}}
                <button type="button" data-dialog-open="congregation-quick-add" aria-haspopup="dialog" aria-label="Add a congregation"
                    class="inline-flex w-9 shrink-0 cursor-pointer items-center justify-center rounded-md border border-solid border-gray-500 bg-white text-gray-600 transition-colors hover:bg-gray-50 hover:text-gray-900 motion-reduce:transition-none disabled:cursor-not-allowed disabled:opacity-50 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                    <x-icon name="add" class="size-5" />
                </button>
            </x-slot:after>
        </x-select>

        <x-select name="status" label="Status" required>
            @foreach ($statuses as $key => $status)
                <option value="{{ $key }}" @selected(old('status', $volunteer?->status ?? 'waiting') === $key)>{{ $status['nicename'] }}</option>
            @endforeach
        </x-select>

        <fieldset id="departments" class="m-0 min-w-0 border-0 p-0 sm:col-span-2"
            @if ($departmentsError) aria-describedby="departments-error" @endif>
            <legend class="float-none mb-1 w-auto p-0 text-sm/6 font-medium text-gray-900 dark:text-gray-100">
                Departments <span class="font-normal text-gray-600 dark:text-gray-400">(required)</span>
            </legend>
            @if ($departmentsError)
                <p id="departments-error" class="mt-0 mb-1 text-sm text-red-700 dark:text-red-400">{{ $departmentsError }}</p>
            @endif
            {{-- Scrolls inside itself when there are many; every checkbox is focusable, so
                 keyboard users scroll it by tabbing through. --}}
            <div @class([
                'max-h-48 scroll-py-2 space-y-1 overflow-y-auto rounded-md border border-solid bg-white p-3 dark:bg-gray-900',
                'border-gray-300 dark:border-gray-700' => ! $departmentsError,
                'border-2 border-red-600 dark:border-red-400' => $departmentsError,
            ])>
                @forelse ($departments as $department)
                    <x-checkbox name="departments[]" :value="$department->id" :id="'dept-'.$department->id" :label="$department->name"
                        :checked="$selectedDepartments->contains((string) $department->id)" />
                @empty
                    <p class="m-0 text-sm text-gray-600 dark:text-gray-400">No departments yet — add one under Department management.</p>
                @endforelse
            </div>
        </fieldset>

        <x-textarea name="notes_public" label="Notes (public)" :value="$volunteer?->notes_public" rows="3"
            help="Shown in volunteer lists and generated emails." />
        <x-textarea name="notes_internal" label="Notes (internal)" :value="$volunteer?->notes_internal" rows="3"
            help="Only visible to managers — never shown publicly." />
    </div>
</fieldset>

<div class="mt-8 flex flex-wrap items-center gap-3">
    @unless ($readOnly)
        <x-button variant="primary" type="submit">Save</x-button>
        <x-button variant="link" :href="($returnTo ?? null) ?: route('volunteers.index')">Cancel</x-button>
    @else
        @if ($returnTo ?? null)
            <x-button :href="$returnTo">Back</x-button>
        @else
            <x-button :href="route('volunteers.index')">Back to list</x-button>
        @endif
    @endunless
</div>

{{-- Inline quick-add congregation (T-033 #14). Pushed to the end of <body> so it isn't
     inside the volunteer <form>: its own <form> means Enter adds the congregation instead of
     submitting the volunteer (A-25). The JS posts the fields as JSON. --}}
@push('modals')
<x-modal id="congregation-quick-add" title="Add a congregation" data-url="{{ route('congregations.store') }}">
    <form id="congregation-quick-add-form" class="m-0 space-y-4" data-quick-add-form novalidate>
        {{-- Announced when filled; clearing it first lets a repeated message be read again. --}}
        <p id="quick-cong-error" role="alert" data-quick-add-error class="m-0 text-sm text-red-700 dark:text-red-400"></p>
        <x-input name="quick_cong_name" id="quick-cong-name" label="Name" autofocus autocomplete="off" aria-describedby="quick-cong-error" />
        <x-input type="email" name="quick_cong_email" id="quick-cong-email" label="Email (optional)" autocomplete="off" />
    </form>
    <x-slot:footer>
        <x-button data-dialog-close>Cancel</x-button>
        <x-button variant="primary" type="submit" form="congregation-quick-add-form" data-quick-add-save>Add congregation</x-button>
    </x-slot:footer>
</x-modal>
@endpush
