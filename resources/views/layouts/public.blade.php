<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $toolName ?? 'Volunteer status' }}</title>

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
    <div class="container py-4" style="max-width: 50rem;">
        @yield('content')

        <hr class="mt-5">
        <p class="small text-body-secondary text-center mb-0">{{ $toolName ?? '' }} — read-only shared view.</p>
    </div>
</body>
</html>
