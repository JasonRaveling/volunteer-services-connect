<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    /**
     * Shown whatever the broker's outcome (sent, unknown email, throttled), so the
     * form can't be used to find out which addresses have an account.
     */
    public const GENERIC_STATUS = 'If an account exists for that email address, we have sent a password reset link to it.';

    /** Per-IP and per-email limits (T-111), on top of the broker's own per-email throttle. */
    public const MAX_PER_IP_PER_MINUTE = 5;

    public const MAX_PER_EMAIL_PER_HOUR = 3;

    /**
     * The trait's sendResetLinkEmail(), changed so every request answers the same way
     * in the same time (T-111, T-109 L-5): the token and the email are made after the
     * response has been sent, and requests over the limits get the same message but
     * no email.
     */
    public function sendResetLinkEmail(Request $request): JsonResponse|RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'string', 'email']])['email'];

        if ($this->withinLimits($request, $email)) {
            $credentials = $this->credentials($request);

            app()->terminating(function () use ($credentials) {
                try {
                    $this->broker()->sendResetLink($credentials);
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return $this->genericResponse($request);
    }

    /**
     * Counts this request against the limits; false when one is used up. A request
     * refused by the IP limit doesn't count against the email, so one IP can't
     * use up an address's quota faster than the IP limit allows.
     */
    private function withinLimits(Request $request, string $email): bool
    {
        $ipKey = 'forgot-password:ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, self::MAX_PER_IP_PER_MINUTE)) {
            return false;
        }
        RateLimiter::hit($ipKey, 60);

        $emailKey = 'forgot-password:email:'.hash('sha256', Str::lower(trim($email)));
        if (RateLimiter::tooManyAttempts($emailKey, self::MAX_PER_EMAIL_PER_HOUR)) {
            return false;
        }
        RateLimiter::hit($emailKey, 3600);

        return true;
    }

    private function genericResponse(Request $request): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => self::GENERIC_STATUS], 200)
            : back()->with('status', self::GENERIC_STATUS);
    }
}
