<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // When an admin last chose "Not now" on the set-up-2FA prompt (shown again after 30 days).
            $table->timestamp('two_factor_prompt_dismissed_at')->nullable()->after('two_factor_last_used_step');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_prompt_dismissed_at');
        });
    }
};
