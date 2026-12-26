<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * T-090: the first-admin seeder reads ADMIN_* through config (ivs.first_admin), so a
 * cached configuration (where env() returns nothing from .env) still gets .env's values.
 */
class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // As with cached config: the values exist only in config, never in the environment.
        foreach (['ADMIN_EMAIL', 'ADMIN_NAME', 'ADMIN_PASSWORD'] as $key) {
            $this->assertFalse(getenv($key), "{$key} must not be in the test environment.");
            $this->assertArrayNotHasKey($key, $_ENV);
            $this->assertArrayNotHasKey($key, $_SERVER);
        }
    }

    public function test_it_uses_the_configured_email_name_and_password(): void
    {
        config(['ivs.first_admin' => [
            'email' => 'boss@example.org',
            'name' => 'Pat Boss',
            'password' => 'configured-secret-123',
        ]]);

        Artisan::call('db:seed', ['--class' => AdminUserSeeder::class]);
        $output = Artisan::output();

        $admin = User::where('email', 'boss@example.org')->firstOrFail();
        $this->assertSame('Pat Boss', $admin->name);
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('configured-secret-123', $admin->password));
        $this->assertSame(1, User::count());
        $this->assertSame(count(config('ivs.default_templates')), EmailTemplate::where('user_id', $admin->id)->count());
        $this->assertStringContainsString('boss@example.org', $output);

        // Never in the activity log.
        $this->assertStringNotContainsString('configured-secret-123', DB::table('activity_log')->get()->toJson());
        $this->assertStringNotContainsString($admin->password, DB::table('activity_log')->get()->toJson());
    }

    public function test_without_a_configured_password_it_prints_a_random_one(): void
    {
        config(['ivs.first_admin.password' => null]);

        Artisan::call('db:seed', ['--class' => AdminUserSeeder::class]);
        $output = Artisan::output();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('Administrator', $admin->name);
        $this->assertMatchesRegularExpression('/Password: (\S{16})/', $output);
        preg_match('/Password: (\S{16})/', $output, $m);
        $this->assertTrue(Hash::check($m[1], $admin->password));
    }

    public function test_an_existing_admin_is_left_alone(): void
    {
        $existing = User::factory()->create(['email' => 'boss@example.org', 'name' => 'Old Name']);
        config(['ivs.first_admin.email' => 'boss@example.org', 'ivs.first_admin.password' => 'new-password-123']);

        Artisan::call('db:seed', ['--class' => AdminUserSeeder::class]);

        $this->assertSame('Old Name', $existing->fresh()->name);
        $this->assertFalse(Hash::check('new-password-123', $existing->fresh()->password));
        $this->assertStringContainsString('already exists', Artisan::output());
    }

    public function test_demo_data_finds_the_configured_admin(): void
    {
        config(['ivs.first_admin.email' => 'boss@example.org']);

        Artisan::call('db:seed', ['--class' => DemoDataSeeder::class]);

        $this->assertTrue(User::where('email', 'boss@example.org')->where('is_admin', true)->exists());
        $this->assertFalse(User::where('email', 'admin@example.com')->exists());
    }
}
