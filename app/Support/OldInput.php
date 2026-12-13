<?php

namespace App\Support;

/**
 * Keeps flashed "old input" in the shape the forms expect (F-09 / T-034).
 *
 * After a failed validation, Laravel flashes the raw request input and the views
 * re-fill fields with old('field'). A crafted request such as first_name[]=x would
 * then put an array where a view expects a string, and rendering it is a 500. Rather
 * than guard every input in every view (Bootstrap now, Tailwind components later),
 * we clean the old input once: plain fields keep scalars only, and the few array
 * fields keep only the leaves listed here.
 */
class OldInput
{
    /**
     * Array fields => the allowed leaf paths below them ("*" = one key segment).
     * Add a form's array field here, or old() will not refill it.
     *
     * @var array<string, list<string>>
     */
    public const ARRAY_FIELDS = [
        'departments' => ['*'],                // volunteers: departments[]
        'overseers' => ['*.name', '*.email'],  // departments: overseers[i][name|email]
    ];

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    public static function clean(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            if (array_key_exists($key, self::ARRAY_FIELDS)) {
                if (is_array($value)) {
                    $clean[$key] = self::keepLeaves($value, self::ARRAY_FIELDS[$key]);
                }
            } elseif (self::isPlain($value)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Rebuild $value from only the plain leaves whose path matches one of $patterns.
     *
     * @param  array<array-key, mixed>  $value
     * @param  list<string>  $patterns
     * @return array<array-key, mixed>
     */
    private static function keepLeaves(array $value, array $patterns, string $prefix = ''): array
    {
        $kept = [];

        foreach ($value as $key => $child) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($child)) {
                $children = self::keepLeaves($child, $patterns, $path);
                if ($children !== []) {
                    $kept[$key] = $children;
                }
            } elseif (self::isPlain($child) && self::matches($path, $patterns)) {
                $kept[$key] = $child;
            }
        }

        return $kept;
    }

    /** @param  list<string>  $patterns */
    private static function matches(string $path, array $patterns): bool
    {
        $segments = explode('.', $path);

        foreach ($patterns as $pattern) {
            $parts = explode('.', $pattern);

            if (count($parts) === count($segments)
                && array_filter($parts, fn ($part, $i) => $part !== '*' && $part !== $segments[$i], ARRAY_FILTER_USE_BOTH) === []) {
                return true;
            }
        }

        return false;
    }

    private static function isPlain(mixed $value): bool
    {
        return is_scalar($value) || $value === null;
    }
}
