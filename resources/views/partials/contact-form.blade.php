{{-- "Contacted on" form + "Last contacted …" summary for one Emails-page item (T-085 §3,
     T-086), shared by congregations and departments.
     @include('partials.contact-form', ['contactable' => $congregation, 'prefix' => 'boe-3'])
     Works as a plain form post; resources/js/contact-date.js saves it without a reload.
     A save turns the button into "Saved" (check icon + text, data-state="saved") for 2s, like
     the Copy buttons, and is announced in the shared live region (announce.js); the status
     line below shows only errors and the older-date note (T-094). --}}
@php
    $noun = $contactable->contactNoun();
    $bag = \App\Http\Controllers\ContactController::errorBag($contactable);
    $error = isset($errors) ? $errors->getBag($bag)->first('contacted_on') : null;
    $today = \App\Models\Setting::today();
    // old() only for the item whose save failed; every other item shows today.
    $value = $error ? old('contacted_on', $today) : $today;
    $value = is_string($value) ? $value : $today;
    $flash = session('contact_status');
    $mine = is_array($flash) && ($flash['key'] ?? null) === $contactable->contactKey();
    $status = $mine ? ($flash['message'] ?? null) : null;
    $statusError = $mine && ($flash['state'] ?? null) === 'error';
    // A no-JS save: the button stays "Saved" until the next load. Only the older-date note
    // ("The last contact is still …") is also shown as text; plain success has no line.
    $saved = $mine && ! $statusError;
    if ($saved && ($flash['became_latest'] ?? true)) {
        $status = null;
    }
    $latest = $contactable->latestContact;
    $inputId = $prefix.'-contacted-on';
    $describedBy = trim(($error ? $inputId.'-error ' : '').$prefix.'-contact-last '.$prefix.'-contact-status');
@endphp

<form method="POST" action="{{ route($noun.'s.contacts.store', $contactable) }}" class="m-0 mt-4 mb-4" data-contact-form data-contact-noun="{{ $noun }}" data-contact-name="{{ $contactable->name }}" novalidate>
    @csrf
    @if (request()->query('assigned') === 'me')
        {{-- Keeps the Emails-page filter after a no-JS save (T-089 §2.6). --}}
        <input type="hidden" name="assigned" value="me">
    @endif
    <div class="flex flex-wrap items-start gap-x-6 gap-y-2">
        <div class="min-w-0 max-w-full">
            <div class="sm:flex sm:items-stretch">
                <label for="{{ $inputId }}" class="{{ \App\View\InputGroup::ADDON }} sm:min-w-32">Contacted on</label>
                <div class="mt-1 flex min-w-0 sm:mt-0">
                    <input type="date" id="{{ $inputId }}" name="contacted_on" required value="{{ $value }}" max="{{ $today }}" min="2000-01-01"
                        aria-describedby="{{ $describedBy }}" @if ($error) aria-invalid="true" autofocus @endif
                        data-contact-input
                        class="{{ \App\View\InputGroup::FIELD }} min-h-9 sm:flex-none sm:rounded-l-none">
                    {{-- Its name stays "Save contact date for …" in every state: while "Saved"
                         shows, "Save" is only visually hidden and "Saved" is aria-hidden (the
                         live region says it). min-w keeps the width from jumping. --}}
                    <button type="submit" data-contact-submit @if ($saved) data-state="saved" @endif class="{{ \App\View\InputGroup::BUTTON }} group min-h-9 min-w-22 justify-center gap-x-1 data-[state=saving]:cursor-wait data-[state=saving]:opacity-75 data-[state=saved]:text-green-800 dark:data-[state=saved]:text-green-300"><x-icon name="saved" class="hidden size-4 group-data-[state=saved]:block" /><span class="group-data-[state=saved]:sr-only">Save</span><span aria-hidden="true" class="hidden group-data-[state=saved]:inline">Saved</span><span class="sr-only"> contact date for {{ $contactable->name }}</span></button>
                </div>
            </div>
            <p id="{{ $inputId }}-error" class="mt-1 mb-0 text-sm text-red-700 dark:text-red-400" data-contact-error @unless ($error) hidden @endunless><x-icon name="save-failed" class="mr-1 size-4 align-[-0.125em]" /><span data-contact-error-text>{{ $error }}</span></p>
        </div>
        <div class="text-sm/6">
            <p id="{{ $prefix }}-contact-last" class="m-0 text-gray-700 dark:text-gray-300" data-contact-last>
                @if ($latest)
                    Last contacted <time datetime="{{ $latest->contacted_on->toDateString() }}">{{ $latest->dateLabel() }}</time> by {{ $latest->byName() }}.
                @else
                    Not contacted yet.
                @endif
            </p>
            <p class="m-0"><x-link :href="$contactable->contactShowRoute().'#contact-history'">View contact history<span class="sr-only"> for {{ $contactable->name }}</span></x-link></p>
        </div>
    </div>
    {{-- Errors and the older-date note only. Empty (no whitespace) until there's a message, so
         it takes no space; it stays in the DOM (not display:none) so screen readers announce
         what the script puts in it. --}}
    <p id="{{ $prefix }}-contact-status" role="status" @if ($statusError) data-state="error" @endif class="m-0 mt-2 empty:mt-0 text-sm/6 text-green-800 dark:text-green-300 data-[state=error]:text-red-700 dark:data-[state=error]:text-red-400" data-contact-status>@if ($status)<x-icon :name="$statusError ? 'save-failed' : 'saved'" class="mr-1 size-4 align-[-0.125em]" />{{ $status }}@endif</p>
    {{-- Icons for the script's status messages (decorative; the text carries the meaning). --}}
    <template data-contact-icon="saved"><x-icon name="saved" class="mr-1 size-4 align-[-0.125em]" /></template>
    <template data-contact-sign-in><a href="{{ route('login') }}" class="font-medium underline underline-offset-2">Sign in again</a></template>
    <template data-contact-icon="error"><x-icon name="save-failed" class="mr-1 size-4 align-[-0.125em]" /></template>
</form>
