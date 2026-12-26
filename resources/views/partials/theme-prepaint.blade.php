{{-- Set the colour theme before paint to avoid a flash of the wrong theme (the same script
     as layouts/app; T-107 shares it with the public layout). Inline scripts need the CSP
     nonce (App\Http\Middleware\SecurityHeaders). Same localStorage key ('theme') as the app. --}}
<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        try {
            var t = localStorage.getItem('theme') || 'auto';
            var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            var resolved = t === 'auto' ? (dark ? 'dark' : 'light') : t;
            // data-theme drives Tailwind's dark: variant (resources/css/app.css).
            document.documentElement.setAttribute('data-theme', resolved);
            // The choice itself picks the Theme button's icon (T-051).
            document.documentElement.setAttribute('data-theme-choice', t);
        } catch (e) {}
    })();
</script>
