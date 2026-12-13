{{-- Dropdown (user menu, theme menu): a disclosure, not an ARIA menu (T-033 Part 3 #12,
     T-048 §4.15). Behaviour: resources/js/disclosure.js (data-disclosure="dropdown":
     Enter/Space/ArrowDown open, arrows/Tab move, Esc and outside click close).
     <x-dropdown id="user-menu">
         <x-slot:trigger>{{ $user->name }}</x-slot:trigger>
         <x-dropdown.item href="…">Profile</x-dropdown.item>
         <x-dropdown.divider />
     </x-dropdown>
     The trigger slot's text is the button's name (add sr-only text for more context, e.g.
     "Theme<span class="sr-only">: Auto</span>"). align: right (default), left, or nav
     (left while the navbar is stacked, right from lg). :caret="false" drops the chevron
     (icon-only triggers, e.g. the theme menu; T-051). --}}
@props(['id', 'trigger', 'align' => 'right', 'triggerClass' => null, 'caret' => true])

@php
    $position = match ($align) {
        'left' => 'left-0',
        'nav' => 'left-0 lg:left-auto lg:right-0',
        default => 'right-0',
    };
@endphp

{{-- nav: below lg the panel is placed against the nearest positioned ancestor (the
     navbar's utility list, which must be `relative`), so a trigger far to the right can't
     push a 12rem panel off a 320px screen. --}}
<div {{ $attributes->class($align === 'nav' ? 'lg:relative' : 'relative') }}>
    <button type="button" id="{{ $id }}-button" aria-expanded="false" aria-controls="{{ $id }}" data-disclosure="dropdown"
        @class([
            $triggerClass ?? 'inline-flex min-h-9 items-center gap-x-1 rounded-md border-0 bg-transparent px-2 py-1 text-sm font-medium text-gray-700 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white',
            'group cursor-pointer transition-colors motion-reduce:transition-none',
        ])>
        {{ $trigger }}
        @if ($caret)
        <x-icon name="caret" class="size-4 transition-transform group-aria-expanded:rotate-180 motion-reduce:transition-none" />
        @endif
    </button>
    <div id="{{ $id }}" hidden
        class="absolute {{ $position }} z-20 mt-2 w-48 max-w-[calc(100vw-1rem)] origin-top-right rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
        {{ $slot }}
    </div>
</div>
