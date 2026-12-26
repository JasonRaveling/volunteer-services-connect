<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- A distinct title per page (A-07). A view may set the page part with @section('title', '…'). --}}
    <title>{{ \App\Support\PageTitle::for(request()->route()?->getName(), $toolName ?? '', html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)) }}</title>
    {{-- Favicons (T-067): logo C's mark; rebuild with `node scripts/build-favicons.mjs`. --}}
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    {{-- Auto light/dark by default, with a Light/Dark/Auto switcher (T-107; before that the
         share pages were light only). Without JS the page stays light (data-theme above). --}}
    @include('partials.theme-prepaint')

    {{-- Its own small entry (theme switcher + list/table toggle), not the full app.js. --}}
    @vite(['resources/css/app.css', 'resources/js/public.js'])
</head>
<body class="min-h-full bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
    {{-- Landmarks (A-17): header, main, footer. There is no site navigation on share pages. --}}
    {{-- A page can ask for the wide container with @section('wide', '1'): the share page's
         volunteer table uses 1152px from lg up (T-105, Option C). Others stay 768px. --}}
    <div @class(['mx-auto max-w-3xl px-4 py-6 sm:px-6', 'lg:max-w-6xl' => trim($__env->yieldContent('wide')) !== ''])>
        {{-- The logo (T-095), as a plain span: share pages have no site navigation to link to. --}}
        {{-- The theme switcher sits at the top right, on the logo's row (T-107): the same
             icon-only menu as the app header (T-051, resources/js/theme.js). --}}
        <header class="mb-8 flex items-center justify-between gap-4">
            <x-logo :name="$toolName ?? ''" />
            <x-dropdown id="theme-menu" :caret="false"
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
        </header>

        <main id="main">
            @yield('content')
        </main>

        <footer class="mt-12 border-t border-gray-200 pt-4 dark:border-gray-800">
            <p class="m-0 text-center text-sm text-gray-600 dark:text-gray-400">Read-only shared view.</p>
        </footer>
    </div>
</body>
</html>
