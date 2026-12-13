<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * T-026 (D-007): security keys move from laragear/webauthn to laravel/passkeys.
 * The old rows can't be carried over (laragear kept a PEM public key; the new
 * package stores web-auth's credential record with a COSE key), so they're dropped:
 * anyone who had added a key must add it again. Their authenticator app and recovery
 * codes are untouched; a user whose only method was a key has two-factor sign-in off
 * after this migration (their recovery codes are removed too, as for "turn off").
 *
 * Table as in laravel/passkeys' own migration (v0.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('webauthn_credentials')) {
            $keyOnly = DB::table('webauthn_credentials')
                ->where('authenticatable_type', 'App\\Models\\User')
                ->pluck('authenticatable_id')
                ->unique();
            $withApp = DB::table('users')->whereIn('id', $keyOnly)->whereNotNull('two_factor_confirmed_at')->pluck('id');
            DB::table('two_factor_recovery_codes')->whereIn('user_id', $keyOnly->diff($withApp))->delete();

            Schema::drop('webauthn_credentials');
        }

        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
