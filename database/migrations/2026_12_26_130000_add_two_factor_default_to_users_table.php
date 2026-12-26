<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two-factor method the challenge asks for first (T-116/T-117): 'app', 'key' or null
 * (the standard order). See User::defaultTwoFactorMethod().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_default', 8)->nullable()->after('two_factor_last_used_step');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_default');
        });
    }
};
