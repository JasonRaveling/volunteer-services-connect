{{-- Theme switcher (light / dark / auto), resources/js/theme.js (T-051), shared by
     layouts/app (align "nav") and layouts/public (T-107). An icon-only menu button showing
     the current choice: the icon follows <html data-theme-choice> (set before paint by
     partials/theme-prepaint, so it never flashes); the name is the sr-only text,
     "Theme: Dark", kept current by theme.js.
     @include('partials.theme-menu', ['align' => 'nav']) --}}
<x-dropdown id="theme-menu" :align="$align ?? 'right'" :caret="false"
    trigger-class="inline-flex size-9 items-center justify-center rounded-md border-0 bg-transparent text-gray-600 hover:bg-gray-100 hover:text-gray-900 aria-expanded:bg-gray-100 aria-expanded:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white dark:aria-expanded:bg-gray-800 dark:aria-expanded:text-white forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText]">
    <x-slot:trigger>
        <x-icon name="theme-light" class="hidden size-5 in-data-[theme-choice=light]:block" data-theme-icon="light" />
        <x-icon name="theme-dark" class="hidden size-5 in-data-[theme-choice=dark]:block" data-theme-icon="dark" />
        <x-icon name="theme-auto" class="block size-5 in-data-[theme-choice=dark]:hidden in-data-[theme-choice=light]:hidden" data-theme-icon="auto" />
        <span class="sr-only" data-theme-current>Theme: Auto</span>
    </x-slot:trigger>
    <x-dropdown.item icon="theme-light" data-theme-value="light" aria-pressed="false" data-disclosure-close>Light</x-dropdown.item>
    <x-dropdown.item icon="theme-dark" data-theme-value="dark" aria-pressed="false" data-disclosure-close>Dark</x-dropdown.item>
    <x-dropdown.item icon="theme-auto" data-theme-value="auto" aria-pressed="false" data-disclosure-close>Auto</x-dropdown.item>
</x-dropdown>
