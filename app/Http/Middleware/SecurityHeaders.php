<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side defences (audit F-01): a nonce-based CSP so injected markup can't
 * run script, no framing, no MIME sniffing, and no Referer leaks of share-link
 * tokens.
 *
 * Inline scripts must carry the per-request nonce: <script nonce="{{ Vite::cspNonce() }}">.
 * Inline event handlers (onclick="…") are blocked; use a JS module instead.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Set before the view renders so @vite tags and inline scripts get the nonce.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        // Share pages carry their token in the URL: never send it anywhere.
        $headers->set('Referrer-Policy', $request->is('o/*') ? 'no-referrer' : 'same-origin');

        if (app()->environment('production') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    protected function contentSecurityPolicy(string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'"];
        $style = ["'self'", "'unsafe-inline'"];
        $connect = ["'self'"];

        // `npm run dev`: assets and HMR come from the Vite dev server.
        if (Vite::isRunningHot()) {
            $origin = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');
            $script[] = $origin;
            $style[] = $origin;
            $connect[] = $origin;
            $connect[] = preg_replace('#^http#', 'ws', $origin);
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            // Inline style attributes are needed by email bodies (status colours,
            // Quill formatting) and a few layout tweaks. Styles can't run script.
            'style-src '.implode(' ', $style),
            "img-src 'self' data:",
            "font-src 'self' data:",
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
