<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * T-062: the product name is hard-coded ("VS Connect", config ivs.tool_name) and is no
 * longer a setting, so drop the stored tool_name row. Nothing reads it any more.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'tool_name')->delete();
    }

    /**
     * Deliberately a no-op: the deleted value (possibly a custom name) can't be recovered,
     * and the code no longer reads a tool_name row, so recreating one would do nothing.
     */
    public function down(): void {}
};
