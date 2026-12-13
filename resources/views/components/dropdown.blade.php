{{-- Dropdown (user menu, theme menu): a disclosure, not an ARIA menu (T-033 Part 3 #12,
     T-048 §4.15). Behaviour: resources/js/disclosure.js (data-disclosure="dropdown":
     Enter/Space/ArrowDown open, arrows/Tab move, Esc and outside click close).
     <x-dropdown id="user-menu">
         <x-slot:trigger>{{ $user->name }}</x-slot:trigger>
         <x-dropdown.item href="…">Profile</x-dropdown.item>
         <x-dropdown.divider />
     </x-dropdown>
     The trigger slot's text is the button's name (add sr-only text for more context, e.g.
     "Theme<span class="tw:sr-only">: Auto</span>"). align: right (default), left, or nav
     (left while the navbar is stacked, right from lg). --}}
@props(['id', 'trigger', 'align' => 'right', 'triggerClass' => null])

@php
    $position = match ($align) {
        'left' => 'tw:left-0',
        'nav' => 'tw:left-0 tw:lg:left-auto tw:lg:right-0',
        default => 'tw:right-0',
    };
@endphp

{{-- nav: below lg the panel is placed against the nearest positioned ancestor (the
     navbar's utility list, which must be `relative`), so a trigger far to the right can't
     push a 12rem panel off a 320px screen. --}}
<div {{ $attributes->class($align === 'nav' ? 'tw:lg:relative' : 'tw:relative') }}>
    <button type="button" id="{{ $id }}-button" aria-expanded="false" aria-controls="{{ $id }}" data-disclosure="dropdown"
        @class([
            $triggerClass ?? 'tw:inline-flex tw:min-h-9 tw:items-center tw:gap-x-1 tw:rounded-md tw:border-0 tw:bg-transparent tw:px-2 tw:py-1 tw:text-sm tw:font-medium tw:text-gray-700 tw:hover:text-gray-900 tw:dark:text-gray-300 tw:dark:hover:text-white',
            'tw:group tw:cursor-pointer tw:transition-colors tw:motion-reduce:transition-none',
        ])>
        {{ $trigger }}
        <x-icon name="caret" class="tw:size-4 tw:transition-transform tw:group-aria-expanded:rotate-180 tw:motion-reduce:transition-none" />
    </button>
    <div id="{{ $id }}" hidden
        class="tw:absolute {{ $position }} tw:z-20 tw:mt-2 tw:w-48 tw:max-w-[calc(100vw-1rem)] tw:origin-top-right tw:rounded-md tw:bg-white tw:py-1 tw:shadow-lg tw:ring-1 tw:ring-black/5 tw:dark:bg-gray-800 tw:dark:ring-white/10">
        {{ $slot }}
    </div>
</div>
