<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['key', 'value', 'type'];

    /** Container key for the settings loaded during the current request. */
    private const CACHE = 'settings.values';

    protected static function booted(): void
    {
        // A saved or deleted setting is visible at once (e.g. on the Settings page
        // after Save), not only on the next request.
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    /**
     * Read a setting's value (or a default if it is not set). All settings are read
     * with one query per request (scoped, so queue workers re-read per job), since
     * pages such as the dashboard ask for the same settings many times (F-16).
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (! app()->bound(self::CACHE)) {
            app()->scoped(self::CACHE, fn () => static::query()->pluck('value', 'key')->all());
        }

        return app(self::CACHE)[$key] ?? $default;
    }

    /** Forget the settings read so far in this request; the next get() reads them again. */
    public static function flushCache(): void
    {
        app()->forgetInstance(self::CACHE);
    }

    /** The Settings timezone (calendar days such as share-link expiry and contact dates use it). */
    public static function timezone(): string
    {
        return self::get('timezone', config('ivs.default_settings.timezone'));
    }

    /** Today's date (Y-m-d) in the Settings timezone: the desk's calendar day, not UTC's. */
    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }

    /**
     * Every allowed time format (config ivs.time_formats, flattened from its groups), for
     * validation.
     *
     * @return list<string>
     */
    public static function timeFormats(): array
    {
        return collect(config('ivs.time_formats'))->flatMap(fn (array $group) => array_keys($group))->values()->all();
    }

    /**
     * Grouped formats for {{ response_due_date }}: the yearless ones, then every time format
     * (T-058). Same shape as config ivs.time_formats.
     *
     * @return array<string, array<string, ?string>>
     */
    public static function responseDueDateFormatGroups(): array
    {
        return config('ivs.response_due_date_formats') + config('ivs.time_formats');
    }

    /** @return list<string> */
    public static function responseDueDateFormats(): array
    {
        return collect(self::responseDueDateFormatGroups())->flatMap(fn (array $group) => array_keys($group))->values()->all();
    }

    /**
     * The saved format for {{ response_due_date }}; a missing, empty or unknown value falls
     * back to the default ("F j", e.g. "May 15").
     */
    public static function responseDueDateFormat(): string
    {
        $default = config('ivs.default_settings.response_due_date_format');
        $format = self::get('response_due_date_format', $default);

        return is_string($format) && in_array($format, self::responseDueDateFormats(), true) ? $format : $default;
    }

    /**
     * The date format setting without its time of day (T-098): "m/d/Y g:ia" → "m/d/Y",
     * "j M Y H:i" → "j M Y". Used where a column shows a date only.
     */
    public static function dateOnlyFormat(): string
    {
        $format = self::get('time_format', config('ivs.default_settings.time_format'));
        $date = is_string($format) ? trim(preg_replace('/\s*[gGhH]:i(:s)?\s*[aA]?\s*$/', '', $format)) : '';

        return $date !== '' ? $date : 'M j, Y';
    }

    /**
     * Create or update a setting.
     */
    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
