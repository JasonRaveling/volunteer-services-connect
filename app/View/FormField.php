<?php

namespace App\View;

use Illuminate\Support\ViewErrorBag;

/**
 * Shared wiring for the form components (<x-input>, <x-select>, <x-textarea>,
 * <x-checkbox>; T-041): the error key and default id for a field name, its first
 * error, and the aria-describedby list (error first, then help; T-033 Part 3 #3).
 */
final class FormField
{
    /** "departments[]" → "departments", "user[name]" → "user.name" (Laravel's error/old() key). */
    public static function key(string $name): string
    {
        return trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }

    /** "user[name]" → "user-name": a valid, predictable id. */
    public static function id(string $name): string
    {
        return str_replace('.', '-', self::key($name));
    }

    public static function error(mixed $errors, string $key): ?string
    {
        if (! $errors instanceof ViewErrorBag) {
            return null;
        }

        return $errors->first($key) ?: $errors->first($key.'.*') ?: null;
    }

    /** Space-separated ids, error first; null when there are none. */
    public static function describedBy(string $id, ?string $error, mixed $help, ?string $extra = null): ?string
    {
        $ids = array_filter([
            $error !== null ? $id.'-error' : null,
            filled((string) $help) ? $id.'-help' : null,
            $extra,
        ]);

        return $ids === [] ? null : implode(' ', $ids);
    }
}
