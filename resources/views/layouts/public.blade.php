<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- A distinct title per page (A-07). A view may set the page part with @section('title', '…'). --}}
    <title>{{ \App\Support\PageTitle::for(request()->route()?->getName(), $toolName ?? '', html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)) }}</title>

    {{-- Light only (T-048): share pages are a light island, so there's no theme script. --}}
    @vite(['resources/sass/app.scss', 'resources/css/app.css'])
</head>
<body class="tw:min-h-full tw:bg-gray-50 tw:font-sans tw:text-gray-900 tw:antialiased">
    {{-- Landmarks (A-17): header, main, footer. There is no site navigation on share pages. --}}
    <div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:py-6 tw:sm:px-6">
        <header class="tw:mb-4">
            <p class="tw:m-0 tw:text-sm tw:text-gray-600">{{ $toolName ?? '' }}</p>
        </header>

        <main id="main">
            @yield('content')
        </main>

        <footer class="tw:mt-12 tw:border-t tw:border-gray-200 tw:pt-4">
            <p class="tw:m-0 tw:text-center tw:text-sm tw:text-gray-600">Read-only shared view.</p>
        </footer>
    </div>
</body>
</html>
