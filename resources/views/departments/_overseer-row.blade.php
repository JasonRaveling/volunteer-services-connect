{{-- One overseer row (T-036 follow-up): a fieldset "Overseer N" with labelled Name and Email
     fields and a Remove button named "Remove overseer N". Vars: $index (array key, or
     "__INDEX__" in the <template>), $number (1-based position; department-overseers.js
     renumbers [data-overseer-number] after add/remove), $row (name, email). --}}
<fieldset class="overseer-row m-0 min-w-0 rounded-md border border-solid border-gray-200 p-4 dark:border-gray-800">
    <legend class="float-none w-auto px-1 text-sm font-semibold text-gray-900 dark:text-gray-100">Overseer <span data-overseer-number>{{ $number }}</span></legend>
    <div class="grid items-start gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
        <x-input name="overseers[{{ $index }}][name]" label="Name" :value="$row['name'] ?? ''" autocomplete="off" />
        <x-input type="email" name="overseers[{{ $index }}][email]" label="Email (optional)" :value="$row['email'] ?? ''" autocomplete="off" />
        <div class="sm:pt-7">
            <x-button variant="danger-secondary" data-remove-overseer>Remove<span class="sr-only"> overseer <span data-overseer-number>{{ $number }}</span></span></x-button>
        </div>
    </div>
</fieldset>
