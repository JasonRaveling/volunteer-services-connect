<?php

use Illuminate\Database\Migrations\Migration;

/*
 * T-019 created `webauthn_credentials` here with the first WebAuthn package. T-026 replaced that
 * package with laravel/passkeys, so this migration no longer creates anything (the
 * package is gone). 2026_12_13_100000_switch_security_keys_to_passkeys drops the old
 * table where it exists and creates `passkeys`.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
