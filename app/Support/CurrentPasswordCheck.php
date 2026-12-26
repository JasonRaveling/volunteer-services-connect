<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks a signed-in user's current password (Confirm password page, Profile) with
 * a rate limit (T-111, T-109 L-1): 5 tries a minute per user and IP, shared by every
 * place that asks for the current password, plus 10 an hour per user from any IP
 * (T-118), so a stolen session used from many addresses can't keep guessing. Once
 * over a limit, even the correct password is refused until it resets.
 */
class CurrentPasswordCheck
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public const MAX_ATTEMPTS_PER_USER_PER_HOUR = 10;

    public function __construct(private Request $request) {}

    /**
     * Null when the password is right. Otherwise the error to show: the throttle
     * message, or $wrongMessage for a wrong password (which counts as a try).
     */
    public function error(User $user, mixed $password, string $wrongMessage): ?string
    {
        $limits = [
            $this->key($user) => [self::MAX_ATTEMPTS, self::DECAY_SECONDS],
            'current-password-user:'.$user->getKey() => [self::MAX_ATTEMPTS_PER_USER_PER_HOUR, 3600],
        ];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return self::throttleMessage(RateLimiter::availableIn($key));
            }
        }

        if (is_string($password) && Hash::check($password, $user->getAuthPassword())) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::clear($key);
            }

            return null;
        }

        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return $wrongMessage;
    }

    public static function throttleMessage(int $seconds): string
    {
        $wait = $seconds > 90
            ? (int) ceil($seconds / 60).' minutes'
            : max(1, $seconds).' seconds';

        return 'Too many attempts. Wait '.$wait.', then try again.';
    }

    private function key(User $user): string
    {
        return 'current-password:'.$user->getKey().'|'.$this->request->ip();
    }
}
