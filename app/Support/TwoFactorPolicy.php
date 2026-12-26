<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Who must set up two-factor sign-in (config ivs.two_factor.required, env
 * TWO_FACTOR_REQUIRED). The one place the setting is read, so the forced set-up
 * middleware, views, notices and the admin reset all agree (T-087).
 *
 * Case-insensitive and trimmed. It fails closed (Q-028): any value other than
 * off/admins/all, including an empty one or `true`, means everyone, and a warning
 * naming the value is logged (at most once a day per value, not on every request).
 * Unset means admins (the config default).
 */
final class TwoFactorPolicy
{
    public const OFF = 'off';

    public const ADMINS = 'admins';

    public const ALL = 'all';

    private const VALUES = [self::OFF, self::ADMINS, self::ALL];

    /** @return self::OFF|self::ADMINS|self::ALL */
    public static function current(): string
    {
        $raw = config('ivs.two_factor.required', self::ADMINS);
        $value = is_string($raw) ? strtolower(trim($raw)) : null;

        if (in_array($value, self::VALUES, true)) {
            return $value;
        }

        self::warn($raw);

        return self::ALL;
    }

    private static function warn(mixed $raw): void
    {
        // json_encode quotes strings and escapes newlines, so the value can't fake a log line.
        $shown = is_string($raw)
            ? json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
            : var_export($raw, true);
        $shown = mb_strimwidth($shown, 0, 80, '…');

        try {
            // Once a day per value (php-fpm forgets statics after each request).
            if (! Cache::add('two-factor-policy-warning:'.sha1($shown), true, now()->addDay())) {
                return;
            }
        } catch (Throwable) {
            // No working cache: log anyway; a noisy log beats a silent misconfiguration.
        }

        Log::warning("TWO_FACTOR_REQUIRED has an unknown value ({$shown}), so two-factor sign-in is required for everyone. Use off, admins or all.");
    }
}
