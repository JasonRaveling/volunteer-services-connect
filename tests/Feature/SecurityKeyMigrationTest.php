<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** T-026: the switch migration drops old security keys and tidies up key-only accounts. */
class SecurityKeyMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_keys_are_dropped_and_key_only_users_lose_their_orphaned_codes(): void
    {
        $tfa = app(TwoFactor::class);
        $keyOnly = User::factory()->create();
        $tfa->regenerateRecoveryCodes($keyOnly);
        $withApp = User::factory()->create();
        $tfa->pendingSecret($withApp);
        $tfa->confirm($withApp, $tfa->currentStep() - 5);

        // The database as T-019 left it.
        Schema::drop('passkeys');
        Schema::create('webauthn_credentials', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->morphs('authenticatable');
            $table->timestamps();
        });
        foreach ([$keyOnly, $withApp] as $i => $user) {
            DB::table('webauthn_credentials')->insert(['id' => "key-$i", 'authenticatable_type' => User::class, 'authenticatable_id' => $user->id]);
        }

        (require database_path('migrations/2026_12_13_100000_switch_security_keys_to_passkeys.php'))->up();

        $this->assertFalse(Schema::hasTable('webauthn_credentials'));
        $this->assertTrue(Schema::hasTable('passkeys'));
        $this->assertSame(0, $keyOnly->fresh()->unusedRecoveryCodeCount());
        $this->assertFalse($keyOnly->fresh()->hasTwoFactorEnabled());
        $this->assertSame(TwoFactor::RECOVERY_CODE_COUNT, $withApp->fresh()->unusedRecoveryCodeCount());
        $this->assertTrue($withApp->fresh()->hasTwoFactorEnabled());
    }
}
