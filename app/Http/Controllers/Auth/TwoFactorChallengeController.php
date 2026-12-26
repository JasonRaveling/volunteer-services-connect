<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PendingTwoFactorLogin;
use App\Support\SecurityKeys;
use App\Support\SecurityNotices;
use App\Support\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * The second step of sign-in (T-011 §5): an authenticator code or a recovery code.
 * Only reachable with a pending sign-in from LoginController or a password reset.
 */
class TwoFactorChallengeController extends Controller
{
    /** T-011 A7: 5 wrong codes per minute, per pending sign-in and per IP. */
    public const MAX_ATTEMPTS_PER_MINUTE = 5;

    public const TIMED_OUT = 'For your security, sign-in timed out. Enter your email and password again.';

    public function __construct(private PendingTwoFactorLogin $pending, private TwoFactor $twoFactor) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }

        $user = $this->pending->user();
        $method = $this->method($request->query('method'), $user);
        $throttleSeconds = $this->throttleSeconds($request, $user->getKey());

        return view('auth.two-factor-challenge', [
            'method' => $method,
            'hasApp' => $user->hasAuthenticatorApp(),
            'hasKeys' => $user->hasSecurityKeys(),
            'maskedEmail' => TwoFactor::maskEmail($user->email),
            'throttleSeconds' => $throttleSeconds,
            // T-116 §3: the key prompt starts by itself on arrival, never after a failed
            // try (the redirect back carries a credential error) and never while throttled.
            'autoStart' => $method === 'key'
                && ! $request->session()->get('errors')?->has('credential')
                && $throttleSeconds === 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }

        $user = $this->pending->user();
        $method = $this->method($request->input('method'), $user);
        // Back to the same method. The app needs no ?method= when it's the default (T-116:
        // a user whose default is the key gets ?method=app, or the page would open on the key).
        $back = redirect()->route('two-factor.challenge', $method === 'app' && $user->defaultTwoFactorMethod() === 'app' ? [] : ['method' => $method]);

        if ($this->throttleSeconds($request, $user->getKey()) > 0) {
            return $back; // the page shows the wait, computed on render
        }

        if ($method === 'key') {
            $result = ($assertion = SecurityKeys::decode($request->input('credential')))
                ? app(SecurityKeys::class)->verify($user, $assertion)
                : 'invalid';

            if ($result !== 'ok') {
                return $this->failed($request, $user->getKey(), $back, 'credential', $result === 'unknown'
                    ? 'This key isn\'t registered to your account. Try another key or choose another way below.'
                    : 'That security key didn\'t work. Try again, or choose another way below.');
            }

            return $this->signIn($request, $user, $method);
        }

        $field = $method === 'recovery' ? 'recovery_code' : 'code';
        $input = trim((string) $request->input($field));

        if ($input === '') {
            return $back->withErrors([$field => $method === 'recovery'
                ? 'Enter a recovery code.'
                : 'Enter the 6-digit code from your authenticator app.']);
        }

        if ($method === 'recovery') {
            $ok = $this->twoFactor->useRecoveryCode($user, $input);
            $error = 'That recovery code didn\'t work. Check for typos, or try another unused code.';
        } else {
            $result = preg_match('/^\d{6}$/', TwoFactor::digitsOnly($input))
                ? $this->twoFactor->verifyCode($user, $input)
                : 'format';
            $ok = $result === 'ok';
            $error = match ($result) {
                'format' => 'The code must be 6 digits.',
                'reused' => 'That code was already used. Wait for the next code in your app and enter it.',
                default => 'That code didn\'t work. Try the newest code in your app.',
            };
        }

        if (! $ok) {
            return $this->failed($request, $user->getKey(), $back, $field, $error);
        }

        return $this->signIn($request, $user, $method);
    }

    /** JSON options for navigator.credentials.get(), limited to the pending user's keys. */
    public function keyOptions(Request $request): JsonResponse
    {
        if ($this->guard() || ! $this->pending->user()->hasSecurityKeys()) {
            return response()->json(['message' => self::TIMED_OUT], 409);
        }

        return response()->json(app(SecurityKeys::class)->assertionOptions($this->pending->user()));
    }

    private function signIn(Request $request, User $user, string $method): RedirectResponse
    {
        RateLimiter::clear($this->userKey($user->getKey()));
        $this->pending->clear();

        Auth::login($user);
        $request->session()->regenerate();
        // As after a password sign-in: the password was just checked.
        $request->session()->put('auth.password_confirmed_at', time());

        $redirect = redirect()->intended(route('dashboard'));

        if ($method === 'recovery') {
            $redirect->with('recovery_codes_left', $user->unusedRecoveryCodeCount());
            app(SecurityNotices::class)->send($user, 'recovery_code_used');
        }

        return $redirect;
    }

    /**
     * app | key | recovery: the requested one if the user has it, else their default
     * method (T-116: the stored choice, or app then key), else recovery codes.
     */
    private function method(mixed $requested, User $user): string
    {
        return match (true) {
            $requested === 'recovery' => 'recovery',
            $requested === 'key' && $user->hasSecurityKeys() => 'key',
            $requested === 'app' && $user->hasAuthenticatorApp() => 'app',
            default => $user->defaultTwoFactorMethod() ?? 'recovery',
        };
    }

    /** "Not you? Start again": forget the pending sign-in. */
    public function cancel(): RedirectResponse
    {
        $this->pending->clear();

        return redirect()->route('login');
    }

    /** Send the visitor somewhere sensible if there's no valid pending sign-in. */
    private function guard(): ?RedirectResponse
    {
        if (! $this->pending->exists()) {
            return redirect()->route('login');
        }

        if ($this->pending->expired()) {
            $this->pending->clear();

            return redirect()->route('login')->with('status', self::TIMED_OUT);
        }

        $user = $this->pending->user();

        // The account vanished or its 2FA was reset meanwhile: start again from the password.
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            $this->pending->clear();

            return redirect()->route('login');
        }

        return null;
    }

    private function failed(Request $request, int $userId, RedirectResponse $back, string $field, string $error): RedirectResponse
    {
        RateLimiter::hit($this->userKey($userId), 60);
        RateLimiter::hit($this->ipKey($request), 60);

        if ($this->pending->recordFailure() >= PendingTwoFactorLogin::MAX_FAILURES) {
            $this->pending->clear();

            return redirect()->route('login')
                ->with('status', 'Too many wrong codes. For your security, sign in again.');
        }

        return $back->withErrors([$field => $error]);
    }

    private function throttleSeconds(Request $request, int $userId): int
    {
        $seconds = 0;
        foreach ([$this->userKey($userId), $this->ipKey($request)] as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS_PER_MINUTE)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        return $seconds;
    }

    private function userKey(int $userId): string
    {
        return 'two-factor:user:'.$userId;
    }

    private function ipKey(Request $request): string
    {
        return 'two-factor:ip:'.$request->ip();
    }
}
