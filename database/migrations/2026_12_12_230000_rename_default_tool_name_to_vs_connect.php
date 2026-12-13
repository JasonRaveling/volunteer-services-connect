<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D-002: the product is now "VS Connect". Existing installs seeded the old default
 * tool name into the settings table; update it only if nobody has changed it, so a
 * custom name set by an admin is kept.
 */
return new class extends Migration
{
    private const OLD = 'IVS Email Generator';

    private const NEW = 'VS Connect';

    public function up(): void
    {
        DB::table('settings')->where('key', 'tool_name')->where('value', self::OLD)->update(['value' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'tool_name')->where('value', self::NEW)->update(['value' => self::OLD]);
    }
};
