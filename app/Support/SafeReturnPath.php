<?php

namespace App\Support;

/**
 * Validates a "return to" target passed through a form or query string, so it can only
 * point back into this app (a relative path like "/?open=unknown") and can't be used as
 * an open redirect to another site.
 */
class SafeReturnPath
{
    private const MAX_LENGTH = 500;

    /** The path if it is a safe internal relative path, otherwise null. */
    public static function from(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_LENGTH) {
            return null;
        }

        // One leading slash only: "//host" and "/\host" are treated as other hosts by browsers.
        // No backslashes, whitespace or control characters anywhere (browsers strip or
        // normalise them, which can turn a path into a host).
        if ($value[0] !== '/' || preg_match('/^\/[\/\\\\]|[\\\\\x00-\x20\x7f]/', $value)) {
            return null;
        }

        $parts = parse_url($value);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return null;
        }

        return $value;
    }
}
