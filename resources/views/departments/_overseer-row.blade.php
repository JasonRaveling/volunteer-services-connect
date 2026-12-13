{{-- One overseer row (T-036 follow-up): a fieldset "Overseer N" with labelled Name and Email
     fields and a Remove button named "Remove overseer N". Vars: $index (array key, or
     "__INDEX__" in the <template>), $number (1-based position; department-overseers.js
     renumbers [data-overseer-number] after add/remove), $row (name, email). --}}
<fieldset class="overseer-row tw:m-0 tw:min-w-0 tw:rounded-md tw:border tw:border-solid tw:border-gray-200 tw:p-4 tw:dark:border-gray-800">
    <legend class="tw:float-none tw:w-auto tw:px-1 tw:text-sm tw:font-semibold tw:text-gray-900 tw:dark:text-gray-100">Overseer <span data-overseer-number>{{ $number }}</span></legend>
    <div class="tw:grid tw:items-start tw:gap-4 tw:sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
        <x-input name="overseers[{{ $index }}][name]" label="Name" :value="$row['name'] ?? ''" autocomplete="off" />
        <x-input type="email" name="overseers[{{ $index }}][email]" label="Email (optional)" :value="$row['email'] ?? ''" autocomplete="off" />
        <div class="tw:sm:pt-7">
            <x-button variant="danger-secondary" data-remove-overseer>Remove<span class="tw:sr-only"> overseer <span data-overseer-number>{{ $number }}</span></span></x-button>
        </div>
    </div>
</fieldset>
