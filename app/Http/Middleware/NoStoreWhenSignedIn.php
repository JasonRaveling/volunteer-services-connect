<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in pages are never stored by the browser (T-112, T-109 L-3), so after a
 * sign-out on a shared desk PC the Back button can't show them again. Also covers
 * the response that signs someone in or out.
 */
class NoStoreWhenSignedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $wasSignedIn = $request->user() !== null;

        $response = $next($request);

        if ($wasSignedIn || $request->user() !== null) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
