@php
    $congregation = $congregation ?? null;
    $readOnly = $readOnly ?? false;
    $lock = $lock ?? null;
@endphp

<div class="space-y-4">
    @if ($congregation)
        @include('partials.edit-lock', ['lockable' => $congregation, 'lockRoutePrefix' => 'congregations', 'readOnly' => $readOnly, 'lock' => $lock])
    @endif

    <x-error-summary />
</div>

<fieldset class="m-0 mt-6 min-w-0 border-0 p-0" @disabled($readOnly)>
    <legend class="sr-only">Congregation details</legend>
    <div class="space-y-6">
        <x-input name="name" label="Name" :value="$congregation?->name" required />
        <x-input type="email" name="email" label="Email (optional)" :value="$congregation?->email"
            help="Group email for contacting the congregation's body of elders." />
    </div>
</fieldset>

<div class="mt-8 flex flex-wrap items-center gap-3">
    @unless ($readOnly)
        <x-button variant="primary" type="submit">Save</x-button>
        <x-button variant="link" :href="route('congregations.index')">Cancel</x-button>
    @else
        <x-button :href="route('congregations.index')">Back to list</x-button>
    @endunless
</div>
