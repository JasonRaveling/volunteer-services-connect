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

<div class="space-y-4">
    @if ($department)
        @include('partials.edit-lock', ['lockable' => $department, 'lockRoutePrefix' => 'departments', 'readOnly' => $readOnly, 'lock' => $lock])
    @endif

    <x-error-summary :fields="$summaryFields" />
</div>

<fieldset class="m-0 mt-6 min-w-0 border-0 p-0" @disabled($readOnly)>
    <legend class="sr-only">Department details</legend>
    <div class="space-y-6">
        <x-input name="name" label="Name" :value="$department?->name" required />

        <fieldset class="m-0 min-w-0 border-0 p-0"
            aria-describedby="{{ $overseersError ? 'overseers-error ' : '' }}overseers-help">
            <legend class="float-none mb-1 w-auto p-0 text-sm/6 font-medium text-gray-900 dark:text-gray-100">
                Overseers <span class="font-normal text-gray-600 dark:text-gray-400">(at least one)</span>
            </legend>
            @if ($overseersError)
                <p id="overseers-error" class="mt-0 mb-2 text-sm text-red-700 dark:text-red-400">{{ $overseersError }}</p>
            @endif
            <div id="overseers" class="space-y-3" data-next-index="{{ is_int(array_key_last($overseerRows)) ? array_key_last($overseerRows) + 1 : count($overseerRows) }}">
                @foreach ($overseerRows as $i => $row)
                    @include('departments._overseer-row', ['index' => $i, 'number' => $loop->iteration, 'row' => $row])
                @endforeach
            </div>
            <div class="mt-3">
                <x-button size="sm" data-add-overseer><x-icon name="add-inline" class="size-4" />Add overseer</x-button>
            </div>
            <p id="overseers-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">At least one overseer is required.</p>
        </fieldset>
    </div>
</fieldset>

<div class="mt-8 flex flex-wrap items-center gap-3">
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
