<?php

namespace App\Http\Middleware;

use App\Support\OldInput;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cleans the flashed old input before any view reads it with old(), so a crafted
 * array value can't crash the page a failed form redirects back to (T-034).
 * Runs in the web group, after the session has started.
 */
class SanitizeOldInput
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && is_array($old = $request->session()->get('_old_input'))) {
            // Same key, so it is still dropped at the end of this request like any flash.
            $request->session()->put('_old_input', OldInput::clean($old));
        }

        return $next($request);
    }
}
