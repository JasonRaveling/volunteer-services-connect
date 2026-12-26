<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * A guest form left open longer than the session (20 minutes, T-112) fails the CSRF
 * check: instead of the bare "Page expired" (419), go back to the same form with a
 * notice (T-118). Browsers that send Sec-Fetch-Site: same-origin pass the check anyway,
 * so this is a fallback for clients without that header.
 *
 * Safety (SR rules): it only redirects, it never looks at the password or passphrase;
 * the target is built from a named route (plus the share token from the URL, or the
 * reset token, both checked to be plain tokens), never back()/Referer; only the guest
 * forms below are covered, so signed-in forms keep their 419; only the email is put
 * back in the form; nothing is exempted from CSRF.
 */
class StaleFormRedirect
{
    public const SESSION_KEY = 'stale_form';

    private const TOKEN_PATTERN = '/^[A-Za-z0-9]{1,128}$/';

    public static function render(Throwable $e, Request $request): ?RedirectResponse
    {
        if (! $e instanceof HttpExceptionInterface || $e->getStatusCode() !== 419
            || ! $e->getPrevious() instanceof TokenMismatchException
            || $request->expectsJson() || $request->user() !== null) {
            return null;
        }

        $email = $request->input('email');
        $email = is_string($email) && mb_strlen($email) <= 255 ? $email : null;

        // laravel/ui leaves POST /login unnamed.
        $name = $request->route()?->getName() ?? ($request->is('login') ? 'login' : null);

        return match ($name) {
            'login' => self::back(route('login'), 'This page was open too long, so you weren\'t signed in. Enter your email and password again.', $email),
            'password.email' => self::back(route('password.request'), 'This page was open too long, so nothing was sent. Please try again.', $email),
            'password.update' => self::resetForm($request, $email),
            'share.unlock' => self::shareForm($request),
            default => null,
        };
    }

    private static function resetForm(Request $request, ?string $email): RedirectResponse
    {
        $token = $request->input('token');
        if (! is_string($token) || ! preg_match(self::TOKEN_PATTERN, $token)) {
            // No usable link token: start again from "Forgot password".
            return self::back(route('password.request'), 'This page was open too long, so your password wasn\'t changed. Please ask for a new link.', $email);
        }

        return self::back(
            route('password.reset', array_filter(['token' => $token, 'email' => $email])),
            'This page was open too long, so your password wasn\'t changed. Please try again.',
        );
    }

    private static function shareForm(Request $request): ?RedirectResponse
    {
        $token = $request->route('token');
        if (! is_string($token) || ! preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        return self::back(route('share.show', $token), 'This page was open too long, so your passphrase wasn\'t checked. Enter it again.');
    }

    private static function back(string $url, string $message, ?string $email = null): RedirectResponse
    {
        $response = redirect()->to($url)->with(self::SESSION_KEY, $message);

        return $email !== null ? $response->withInput(['email' => $email]) : $response;
    }
}
