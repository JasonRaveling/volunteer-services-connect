<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

    protected function sendResetLinkResponse(Request $request, $response): JsonResponse|RedirectResponse
    {
        return $this->genericResponse($request);
    }

    protected function sendResetLinkFailedResponse(Request $request, $response): JsonResponse|RedirectResponse
    {
        return $this->genericResponse($request);
    }

    private function genericResponse(Request $request): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => self::GENERIC_STATUS], 200)
            : back()->with('status', self::GENERIC_STATUS);
    }
}
