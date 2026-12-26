{{-- After a guest form was left open past the session (T-118, App\Support\StaleFormRedirect).
     A warning, not a field error: the person did nothing wrong. The form's first field
     (focused on load) also points at it with aria-describedby. --}}
@if (session(\App\Support\StaleFormRedirect::SESSION_KEY))
    <x-alert type="warning" id="stale-form-notice" live :class="$class ?? 'mt-6'">{{ session(\App\Support\StaleFormRedirect::SESSION_KEY) }}</x-alert>
@endif
