@php
    $department = $department ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
    $overseerRows = old('overseers', $department?->overseers->map(fn ($o) => ['name' => $o->name, 'email' => $o->email])->all() ?? []);
    if (empty($overseerRows)) {
        $overseerRows = [['name' => '', 'email' => '']]; // always show at least one row
    }
    // Error-summary links go to the field itself ("overseers.0.email" → #overseers-0-email);
    // "Add at least one overseer" goes to the first name field.
    $firstOverseerKey = array_key_first($overseerRows);
    $summaryFields = ['overseers' => 'overseers-'.$firstOverseerKey.'-name'];
    foreach ($errors->keys() as $key) {
        if (preg_match('/^overseers\.\d+\.(name|email)$/', $key)) {
            $summaryFields[$key] = str_replace('.', '-', $key);
        }
    }
    $overseersError = $errors->first('overseers');
@endphp

<div class="tw:space-y-4">
    @if ($department)
        @include('partials.edit-lock', ['lockable' => $department, 'lockRoutePrefix' => 'departments', 'readOnly' => $readOnly, 'lock' => $lock])
    @endif

    <x-error-summary :fields="$summaryFields" />
</div>

<fieldset class="tw:m-0 tw:mt-6 tw:min-w-0 tw:border-0 tw:p-0" @disabled($readOnly)>
    <legend class="tw:sr-only">Department details</legend>
    <div class="tw:space-y-6">
        <x-input name="name" label="Name" :value="$department?->name" required />

        <fieldset class="tw:m-0 tw:min-w-0 tw:border-0 tw:p-0"
            aria-describedby="{{ $overseersError ? 'overseers-error ' : '' }}overseers-help">
            <legend class="tw:float-none tw:mb-1 tw:w-auto tw:p-0 tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">
                Overseers <span class="tw:font-normal tw:text-gray-600 tw:dark:text-gray-400">(at least one)</span>
            </legend>
            @if ($overseersError)
                <p id="overseers-error" class="tw:mt-0 tw:mb-2 tw:text-sm tw:text-red-700 tw:dark:text-red-400">{{ $overseersError }}</p>
            @endif
            <div id="overseers" class="tw:space-y-3" data-next-index="{{ is_int(array_key_last($overseerRows)) ? array_key_last($overseerRows) + 1 : count($overseerRows) }}">
                @foreach ($overseerRows as $i => $row)
                    @include('departments._overseer-row', ['index' => $i, 'number' => $loop->iteration, 'row' => $row])
                @endforeach
            </div>
            <div class="tw:mt-3">
                <x-button size="sm" data-add-overseer><x-icon name="add-inline" class="tw:size-4" />Add overseer</x-button>
            </div>
            <p id="overseers-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">At least one overseer is required.</p>
        </fieldset>
    </div>
</fieldset>

<div class="tw:mt-8 tw:flex tw:flex-wrap tw:items-center tw:gap-3">
    @unless ($readOnly)
        <x-button variant="primary" type="submit">Save</x-button>
        <x-button variant="link" :href="route('departments.index')">Cancel</x-button>
    @else
        <x-button :href="route('departments.index')">Back to list</x-button>
    @endunless
</div>

<template id="overseer-row-template">
    @include('departments._overseer-row', ['index' => '__INDEX__', 'number' => '', 'row' => []])
</template>
