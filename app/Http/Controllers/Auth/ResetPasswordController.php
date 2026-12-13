<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords {
        sendResetResponse as traitSendResetResponse;
    }

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    private bool $needsSecondFactor = false;

    /**
     * laravel/ui signs the user straight in after a reset. With two-factor sign-in
     * that would skip the second factor, so send them to the challenge instead.
     * A reset never turns 2FA off: access to the mailbox alone isn't enough.
     */
    protected function resetPassword($user, $password)
    {
        $this->setUserPassword($user, $password);
        $user->setRememberToken(Str::random(60));
        $user->save();

        event(new PasswordReset($user));

        if ($user->hasTwoFactorEnabled()) {
            $this->needsSecondFactor = true;
            app(PendingTwoFactorLogin::class)->start($user, remember: false);

            return;
        }

        $this->guard()->login($user);
    }

    protected function sendResetResponse(Request $request, $response)
    {
        if ($this->needsSecondFactor) {
            return redirect()->route('two-factor.challenge')
                ->with('status', 'Your password was changed. Enter your sign-in code to finish.');
        }

        return $this->traitSendResetResponse($request, $response);
    }
}
