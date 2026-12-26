<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\CurrentPasswordCheck;
use Illuminate\Foundation\Auth\ConfirmsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ConfirmPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Confirm Password Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password confirmations and
    | uses a simple trait to include the behavior. You're free to explore
    | this trait and override any functions that require customization.
    |
    */

    use ConfirmsPasswords;

    /** Our own message: the default one doesn't say what to do next. */
    public const WRONG_PASSWORD = 'That password is incorrect. Try again, or use Forgot your password.';

    /**
     * Where to redirect users when the intended url fails.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /** The trait's confirm(), with the current-password rate limit (T-111). */
    public function confirm(Request $request, CurrentPasswordCheck $check): JsonResponse|RedirectResponse
    {
        $request->validate(
            ['password' => ['required']],
            ['password.required' => self::WRONG_PASSWORD],
        );

        if ($error = $check->error($request->user(), $request->input('password'), self::WRONG_PASSWORD)) {
            throw ValidationException::withMessages(['password' => $error]);
        }

        $this->resetPasswordConfirmationTimeout($request);

        return $request->wantsJson()
                    ? new JsonResponse([], 204)
                    : redirect()->intended($this->redirectPath());
    }
}
