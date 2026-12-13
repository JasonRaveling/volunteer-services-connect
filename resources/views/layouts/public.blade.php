<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- A distinct title per page (A-07). A view may set the page part with @section('title', '…'). --}}
    <title>{{ \App\Support\PageTitle::for(request()->route()?->getName(), $toolName ?? '', html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)) }}</title>

    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            try {
                var t = localStorage.getItem('theme') || 'auto';
                var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.setAttribute('data-bs-theme', t === 'auto' ? (dark ? 'dark' : 'light') : t);
            } catch (e) {}
        })();
    </script>

    @vite(['resources/sass/app.scss'])
</head>
<body>
    {{-- Landmarks (A-17): header, main, footer. There is no site navigation on share pages. --}}
    <div class="container py-4" style="max-width: 50rem;">
        <header class="mb-3">
            <p class="small text-body-secondary mb-0">{{ $toolName ?? '' }}</p>
        </header>

        <main id="main">
            @yield('content')
        </main>

        <footer class="mt-5 pt-3 border-top">
            <p class="small text-body-secondary text-center mb-0">Read-only shared view.</p>
        </footer>
    </div>
</body>
</html>
