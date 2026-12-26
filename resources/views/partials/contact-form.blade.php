{{-- "Contacted on" form + "Last contacted …" summary for one Emails-page item (T-085 §3,
     T-086), shared by congregations and departments.
     @include('partials.contact-form', ['contactable' => $congregation, 'prefix' => 'boe-3'])
     Works as a plain form post; resources/js/contact-date.js saves it without a reload and
     fills the status line (present from the start, so screen readers register it). --}}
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
    $latest = $contactable->latestContact;
    $inputId = $prefix.'-contacted-on';
    $describedBy = trim(($error ? $inputId.'-error ' : '').$prefix.'-contact-last '.$prefix.'-contact-status');
@endphp

<form method="POST" action="{{ route($noun.'s.contacts.store', $contactable) }}" class="m-0 mb-4" data-contact-form data-contact-noun="{{ $noun }}" novalidate>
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
                    <button type="submit" data-contact-submit class="{{ \App\View\InputGroup::BUTTON }} min-h-9 data-[state=saving]:cursor-wait data-[state=saving]:opacity-75">Save<span class="sr-only"> contact date for {{ $contactable->name }}</span></button>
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
    <p id="{{ $prefix }}-contact-status" role="status" @if ($statusError) data-state="error" @endif class="m-0 mt-2 min-h-6 text-sm text-green-800 dark:text-green-300 data-[state=error]:text-red-700 dark:data-[state=error]:text-red-400" data-contact-status>
        @if ($status)
            <x-icon :name="$statusError ? 'save-failed' : 'saved'" class="mr-1 size-4 align-[-0.125em]" />{{ $status }}
        @endif
    </p>
    {{-- Icons for the script's status messages (decorative; the text carries the meaning). --}}
    <template data-contact-icon="saved"><x-icon name="saved" class="mr-1 size-4 align-[-0.125em]" /></template>
    <template data-contact-sign-in><a href="{{ route('login') }}" class="font-medium underline underline-offset-2">Sign in again</a></template>
    <template data-contact-icon="error"><x-icon name="save-failed" class="mr-1 size-4 align-[-0.125em]" /></template>
</form>
