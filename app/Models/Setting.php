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

    /**
     * Read a setting's value (or a default if it is not set).
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    /**
     * The product name shown everywhere (D-002, A-29): the admin-editable Settings
     * tool name, or the config default when the settings table isn't available yet
     * (fresh install, migrations, tests).
     */
    public static function toolName(): string
    {
        $default = (string) config('ivs.default_settings.tool_name');

        return (string) rescue(fn () => static::get('tool_name', $default), $default, report: false);
    }

    /**
     * Create or update a setting.
     */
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

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
