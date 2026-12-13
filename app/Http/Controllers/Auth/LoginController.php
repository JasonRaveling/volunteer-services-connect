<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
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
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }

    /**
     * Password first. For users with two-factor sign-in, a correct password only
     * starts a pending sign-in and sends them to the challenge: they're not signed
     * in yet, and "remember me" is applied only after the second factor (T-010 §4).
     */
    protected function attemptLogin(Request $request)
    {
        $provider = $this->guard()->getProvider();
        $credentials = $this->credentials($request);
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user instanceof User || ! $user->hasTwoFactorEnabled()) {
            return $this->guard()->attempt($credentials, $request->boolean('remember'));
        }

        if (! $provider->validateCredentials($user, $credentials)) {
            return false; // counted by ThrottlesLogins as usual
        }

        $this->clearLoginAttempts($request);
        app(PendingTwoFactorLogin::class)->start($user, $request->boolean('remember'));

        throw new HttpResponseException(redirect()->route('two-factor.challenge'));
    }
}
