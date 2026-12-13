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
    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
