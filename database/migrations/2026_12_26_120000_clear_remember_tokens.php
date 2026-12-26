<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Remember me" was removed (T-112): sign-ins must end after SESSION_LIFETIME minutes
 * idle on the shared desk PCs. Clearing every stored token makes existing remember-me
 * cookies (they lasted about 400 days) useless: a cookie only works if its token
 * matches the stored one, and nothing matches null.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        // Nothing to restore: the old tokens are gone on purpose.
    }
};
