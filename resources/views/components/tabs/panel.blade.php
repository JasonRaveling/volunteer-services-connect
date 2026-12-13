{{-- One tab panel for <x-tabs>; focusable (tabindex 0) so its content is reachable right
     after the tab list. --}}
@props(['id', 'tab', 'selected' => false])

<div role="tabpanel" id="{{ $id }}" aria-labelledby="{{ $tab }}" tabindex="0" @unless ($selected) hidden @endunless
    {{ $attributes->class('tw:pt-6') }}>{{ $slot }}</div>
