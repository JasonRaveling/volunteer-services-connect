<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the policy (ivs.two_factor.required = admins|all) applies to the signed-in
 * user and they have no two-factor sign-in yet, send them to set it up. Admins by
 * default (Q-006). Only the pages needed to set it up (or leave) stay reachable.
 */
class EnsureTwoFactorEnabled
{
    public const MESSAGE = 'Two-factor sign-in is required for your account. Set it up to continue.';

    /** Route names that stay open so the user can actually set it up. */
    private const ALLOWED = [
        'profile.two-factor.*',
        'password.confirm',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->hasTwoFactorEnabled() || ! $user->mustUseTwoFactor()
            || $request->routeIs(...self::ALLOWED)
            || $request->is('password/confirm')) { // laravel/ui's POST route has no name
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        // No flash: the setup and confirm-password pages show a lasting notice instead,
        // which survives the confirm-password redirect (partials.two-factor-required-notice).
        return redirect()->route('profile.two-factor.start');
    }
}
