@php
    $congregation = $congregation ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
@endphp

<div class="tw:space-y-4">
    @if ($congregation)
        @include('partials.edit-lock', ['lockable' => $congregation, 'lockRoutePrefix' => 'congregations', 'readOnly' => $readOnly, 'lock' => $lock])
    @endif

    <x-error-summary />
</div>

<fieldset class="tw:m-0 tw:mt-6 tw:min-w-0 tw:border-0 tw:p-0" @disabled($readOnly)>
    <legend class="tw:sr-only">Congregation details</legend>
    <div class="tw:space-y-6">
        <x-input name="name" label="Name" :value="$congregation?->name" required />
        <x-input type="email" name="email" label="Email (optional)" :value="$congregation?->email"
            help="Group email for contacting the congregation's body of elders." />
    </div>
</fieldset>

<div class="tw:mt-8 tw:flex tw:flex-wrap tw:items-center tw:gap-3">
    @unless ($readOnly)
        <x-button variant="primary" type="submit">Save</x-button>
        <x-button variant="link" :href="route('congregations.index')">Cancel</x-button>
    @else
        <x-button :href="route('congregations.index')">Back to list</x-button>
    @endunless
</div>
