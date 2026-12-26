<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PasswordConfirmation;
use App\Support\SecurityKeys;
use App\Support\SecurityNotices;
use App\Support\TwoFactor;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * The signed-in user's own two-factor sign-in (T-011 §2): set up an authenticator
 * app, save recovery codes, create new ones, and turn it off.
 */
class TwoFactorController extends Controller
{
    private const NEW_CODES = 'two_factor.new_codes';

    /** Wrong codes allowed per minute when confirming setup or turning off. */
    private const MAX_ATTEMPTS_PER_MINUTE = 5;

    public function __construct(
        private TwoFactor $twoFactor,
        private UserSessions $sessions,
        private SecurityNotices $notices,
    ) {}

    /** The choice between an authenticator app and a security key (T-038). */
    public function start(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        return view('profile.two-factor.start');
    }

    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasAuthenticatorApp()) {
            return redirect()->route('profile.edit');
        }

        $secret = $this->twoFactor->pendingSecret($user);

        return view('profile.two-factor.setup', [
            'user' => $user,
            'issuer' => $this->twoFactor->issuer(),
            'setupKey' => TwoFactor::groupKey($secret),
            'otpauthUrl' => $this->twoFactor->otpauthUrl($user, $secret),
        ]);
    }

    /** The setup QR code. Only for an unconfirmed secret: an active secret is never shown again. */
    public function qrCode(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->two_factor_secret === null || $user->hasAuthenticatorApp(), 404);

        return response($this->twoFactor->qrCodeSvg($user, $user->two_factor_secret), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasAuthenticatorApp()) {
            return redirect()->route('profile.edit');
        }

        abort_if($user->two_factor_secret === null, 404);

        if ($error = $this->throttled($user)) {
            return back()->withErrors(['code' => $error]);
        }

        $code = TwoFactor::digitsOnly((string) $request->input('code'));
        $error = match (true) {
            $code === '' => 'Enter the 6-digit code from your authenticator app.',
            ! preg_match('/^\d{6}$/', $code) => 'The code must be 6 digits.',
            default => null,
        };

        $step = $error === null ? $this->twoFactor->matchingStep($user->two_factor_secret, $code) : null;

        if ($step === null) {
            RateLimiter::hit($this->limiterKey($user), 60);

            return back()->withErrors(['code' => $error ?? 'That code didn\'t work. Check the app shows '
                .$this->twoFactor->issuer().' and try the newest code. If it keeps failing, check the time on your phone is set automatically.']);
        }

        RateLimiter::clear($this->limiterKey($user));
        $wasOn = $user->hasTwoFactorEnabled(); // a security key may already be set up
        $codes = $this->twoFactor->confirm($user, $step);

        if ($wasOn) {
            activity()->performedOn($user)->causedBy($user)->event('updated')->log('added an authenticator app');
            $this->notices->send($user, 'app_added');

            return redirect()->route('profile.edit')->with('status', 'Authenticator app added.');
        }

        $this->afterSecurityChange($request, $user, 'turned on two-factor sign-in');
        $this->notices->send($user, 'enabled');

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with(self::NEW_CODES, Crypt::encrypt($codes))
            ->with('status', 'Two-factor sign-in is on.');
    }

    /** Remove just the app while a security key remains; otherwise it's "turn off". */
    public function removeApp(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasAuthenticatorApp()) {
            return redirect()->route('profile.edit');
        }

        if (! $user->hasSecurityKeys()) {
            return redirect()->route('profile.two-factor.disable');
        }

        $wasDefault = $user->two_factor_default === 'app';
        $this->twoFactor->removeAuthenticatorApp($user);
        activity()->performedOn($user)->causedBy($user)->event('updated')->log('removed the authenticator app');
        $this->notices->send($user, 'app_removed');

        return redirect()->route('profile.edit')->with('status', $wasDefault
            ? 'Authenticator app removed. You\'ll now be asked for your security key when you sign in.'
            : 'Authenticator app removed.');
    }

    /** Leave setup without turning anything on: the unconfirmed key is thrown away. */
    public function cancel(Request $request): RedirectResponse
    {
        $this->twoFactor->cancelSetup($request->user());

        // During forced set-up the profile would only bounce back to the chooser.
        return redirect()->route($request->user()->mustSetUpTwoFactor() ? 'profile.two-factor.start' : 'profile.edit');
    }

    /** Shown once, straight after the codes are made (they're only stored hashed). */
    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $encrypted = $request->session()->get(self::NEW_CODES);

        if (! $encrypted || ! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        return view('profile.two-factor.recovery-codes', [
            'codes' => Crypt::decrypt($encrypted),
            'regenerated' => (bool) $request->session()->get('two_factor.regenerated'),
            'user' => $request->user(),
            'issuer' => $this->twoFactor->issuer(),
        ]);
    }

    /** "Create new recovery codes?" page, behind password.confirm. */
    public function confirmRegenerate(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        return view('profile.two-factor.regenerate');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        if (! PasswordConfirmation::isFresh($request)) {
            return redirect()->route('profile.two-factor.regenerate.confirm');
        }

        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        activity()->performedOn($user)->causedBy($user)->event('updated')->log('created new recovery codes');

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with(self::NEW_CODES, Crypt::encrypt($codes))
            ->with('two_factor.regenerated', true)
            ->with('status', 'New recovery codes created. Your old codes no longer work.');
    }

    public function confirmDisable(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        return view('profile.two-factor.disable', ['user' => $request->user()]);
    }

    /** Turning off needs the password (password.confirm) AND a current code or a recovery code. */
    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        if ($error = $this->throttled($user)) {
            return back()->withErrors(['code' => $error]);
        }

        // "Use a security key instead": the JS module posts the key's signature.
        if ($assertion = SecurityKeys::decode($request->input('credential'))) {
            if (app(SecurityKeys::class)->verify($user, $assertion) !== 'ok') {
                RateLimiter::hit($this->limiterKey($user), 60);

                return back()->withErrors(['credential' => 'That security key didn\'t work. Try again, or enter a code instead.']);
            }

            return $this->turnOff($request, $user);
        }

        $input = trim((string) $request->input('code'));
        $valid = $input !== '' && (
            (preg_match('/^\d{6}$/', TwoFactor::digitsOnly($input)) && $this->twoFactor->verifyCode($user, $input) === 'ok')
            || $this->twoFactor->useRecoveryCode($user, $input)
        );

        if (! $valid) {
            RateLimiter::hit($this->limiterKey($user), 60);

            $appOn = $user->hasAuthenticatorApp();

            return back()->withErrors(['code' => match (true) {
                $input === '' && $appOn => 'Enter a code from your authenticator app, or a recovery code.',
                $input === '' => 'Enter a recovery code, or use your security key.',
                $appOn => 'That code didn\'t work. Enter a current code from your app or one of your unused recovery codes.',
                default => 'That recovery code didn\'t work. Check for typos, or try another unused code.',
            }]);
        }

        return $this->turnOff($request, $user);
    }

    private function turnOff(Request $request, User $user): RedirectResponse
    {
        RateLimiter::clear($this->limiterKey($user));
        $this->twoFactor->disable($user);
        $this->afterSecurityChange($request, $user, 'turned off two-factor sign-in');
        $this->notices->send($user, 'disabled');

        return redirect()->route('profile.edit')->with('status', 'Two-factor sign-in is off.');
    }

    /** Sign out other devices (old sessions and remember-me cookies predate the change) and log it. */
    private function afterSecurityChange(Request $request, User $user, string $description): void
    {
        $this->sessions->endFor($user, exceptSessionId: $request->session()->getId());
        activity()->performedOn($user)->causedBy($user)->event('updated')->log($description);
    }

    private function throttled(User $user): ?string
    {
        $key = $this->limiterKey($user);

        return RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS_PER_MINUTE)
            ? 'Too many attempts. Wait '.RateLimiter::availableIn($key).' seconds, then try again.'
            : null;
    }

    private function limiterKey(User $user): string
    {
        return 'two-factor-manage:'.$user->getKey();
    }

    /**
     * The method the sign-in challenge asks for first (T-116 §2). Only a method that is
     * set up; both stay usable either way, so no password step and no notice email.
     */
    public function updateDefault(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate([
            'two_factor_default' => [
                'bail', 'required', 'string', 'in:app,key',
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    if (($value === 'app' && ! $user->hasAuthenticatorApp()) || ($value === 'key' && ! $user->hasSecurityKeys())) {
                        $fail('Set up that method before making it your default.');
                    }
                },
            ],
        ], [
            'two_factor_default.required' => 'Choose a default sign-in method.',
            'two_factor_default.string' => 'Choose a default sign-in method.',
            'two_factor_default.in' => 'Choose a default sign-in method.',
        ]);

        $method = $request->input('two_factor_default');
        $user->forceFill(['two_factor_default' => $method])->save();

        return redirect()->route('profile.edit')->with('status', $method === 'app'
            ? 'Your default sign-in method is now your authenticator app.'
            : 'Your default sign-in method is now your security key.');
    }

    /** "Not now" on the admin set-up prompt: hide it for 30 days. */
    public function dismissPrompt(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['two_factor_prompt_dismissed_at' => now()])->save();

        return back()->with('status', 'OK. We\'ll remind you in '.config('ivs.two_factor.prompt_snooze_days', 30).' days.');
    }
}
