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

    {{-- Light only (T-048): share pages are a light island, so there's no theme script. The only
         script is the share page's list/table toggle (T-095), not the full app.js. --}}
    @vite(['resources/css/app.css', 'resources/js/share-view.js'])
</head>
<body class="min-h-full bg-gray-50 font-sans text-gray-900 antialiased">
    {{-- Landmarks (A-17): header, main, footer. There is no site navigation on share pages. --}}
    <div class="mx-auto max-w-3xl px-4 py-6 sm:px-6">
        {{-- The logo (T-095), as a plain span: share pages have no site navigation to link to. --}}
        <header class="mb-8">
            <x-logo :name="$toolName ?? ''" />
        </header>

        <main id="main">
            @yield('content')
        </main>

        <footer class="mt-12 border-t border-gray-200 pt-4">
            <p class="m-0 text-center text-sm text-gray-600">Read-only shared view.</p>
        </footer>
    </div>
</body>
</html>
