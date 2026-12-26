<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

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

    /** Same minimum as Laravel's SessionGuard::attempt(). */
    private const TIMEBOX_MICROSECONDS = 200_000;

    private const DUMMY_HASH_CACHE_KEY = 'auth.login.dummy-hash';

    /**
     * Password first. For users with two-factor sign-in, a correct password only
     * starts a pending sign-in and sends them to the challenge: they're not signed
     * in yet (T-010 §4). There is no "remember me" (T-112): the desk PCs are
     * shared, and a sign-in must end after SESSION_LIFETIME minutes idle.
     *
     * A wrong password must take the same time whatever the account (T-111, T-109
     * L-2): unknown emails, accounts with and without two-factor all run one hash
     * check (unknown emails against a dummy hash) inside one Timebox, and only a
     * correct password may return early.
     */
    protected function attemptLogin(Request $request)
    {
        $guard = $this->guard();
        $provider = $guard->getProvider();
        $credentials = $this->credentials($request);

        $user = (new Timebox)->call(function (Timebox $timebox) use ($provider, $credentials) {
            $user = $provider->retrieveByCredentials($credentials);
            $hash = $user instanceof User ? $user->getAuthPassword() : null;
            $known = is_string($hash) && $hash !== '';
            $password = $credentials['password'] ?? null;

            $matches = Hash::check(is_string($password) ? $password : '', $known ? $hash : $this->dummyHash());
            if (! $matches || ! $known) {
                return null; // counted by ThrottlesLogins as usual
            }

            $timebox->returnEarly();

            return $user;
        }, self::TIMEBOX_MICROSECONDS);

        if ($user === null) {
            return false;
        }

        $provider->rehashPasswordIfRequired($user, $credentials);

        if (! $user->hasTwoFactorEnabled()) {
            $guard->login($user);

            return true;
        }

        $this->clearLoginAttempts($request);
        app(PendingTwoFactorLogin::class)->start($user);

        throw new HttpResponseException(redirect()->route('two-factor.challenge'));
    }

    /** A hash of a random password, made with the current hashing settings. */
    private function dummyHash(): string
    {
        $hash = Cache::get(self::DUMMY_HASH_CACHE_KEY);
        if (! is_string($hash) || Hash::needsRehash($hash)) {
            $hash = Hash::make(Str::random(40));
            Cache::forever(self::DUMMY_HASH_CACHE_KEY, $hash);
        }

        return $hash;
    }
}
