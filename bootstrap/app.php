<?php

use App\Http\Middleware\SanitizeOldInput;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sign a session out once its user's password changes (any device, any driver).
        $middleware->authenticateSessions();

        // CSP (with a per-request nonce), framing, sniffing and Referer headers.
        $middleware->append(SecurityHeaders::class);

        // Drop crafted array values from flashed old input before views re-fill forms.
        $middleware->web(append: [SanitizeOldInput::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // JSON errors (401, 403, 404, 419, 422…) for fetch() callers that ask for
        // JSON (edit-lock heartbeat, congregation quick-add, security-key options),
        // instead of a redirect to an HTML page they can't use (T-006/T-034).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Never put a typed share passphrase into the session when validation fails
        // (Laravel already leaves out the password fields).
        $exceptions->dontFlash(['passphrase']);
    })->create();
