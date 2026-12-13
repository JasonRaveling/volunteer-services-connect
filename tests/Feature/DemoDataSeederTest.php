<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_expected_shape_of_data(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(8, Congregation::count());
        $this->assertSame(1, Congregation::whereNull('email')->count());
        $this->assertSame(6, Department::count());
        $this->assertSame(60, Volunteer::count());
        $this->assertGreaterThan(0, Setting::count());

        foreach (Department::withCount(['overseers', 'volunteers'])->get() as $department) {
            $this->assertGreaterThanOrEqual(1, $department->overseers_count, $department->name);
            $this->assertLessThanOrEqual(3, $department->overseers_count, $department->name);
        }
        $this->assertSame(1, Department::doesntHave('volunteers')->count());

        foreach (array_keys(config('ivs.statuses')) as $status) {
            $this->assertTrue(Volunteer::where('status', $status)->exists(), "no {$status} volunteers");
        }
        $this->assertTrue(Volunteer::has('departments', '>=', 2)->exists());
        $this->assertTrue(Volunteer::whereNotNull('notes_public')->exists());
        $this->assertTrue(Volunteer::whereNotNull('notes_internal')->exists());
    }

    public function test_includes_edge_case_names(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertTrue(Volunteer::where('last_name', "O'Brien")->exists());
        $this->assertTrue(Volunteer::where('first_name', 'José')->exists());
        $this->assertTrue(Volunteer::where('first_name', 'Zoë')->exists());
        $this->assertTrue(Volunteer::where('last_name', '李')->exists());
        $this->assertTrue(Volunteer::whereRaw('length(first_name || last_name) > 60')->exists());
        $this->assertSame(2, Volunteer::whereNull('congregation_id')->count());
    }

    public function test_creates_known_logins_templates_and_share_links(): void
    {
        $this->seed(DemoDataSeeder::class);

        $admin = User::where('is_admin', true)->sole();
        $staff = User::where('email', DemoDataSeeder::STAFF_EMAIL)->sole();
        // T-060: both demo logins use "password" (README "Demo data").
        $this->assertSame('password', DemoDataSeeder::ADMIN_PASSWORD);
        $this->assertSame('password', DemoDataSeeder::STAFF_PASSWORD);
        $this->assertTrue(Hash::check(DemoDataSeeder::ADMIN_PASSWORD, $admin->password));
        $this->assertTrue(Hash::check(DemoDataSeeder::STAFF_PASSWORD, $staff->password));
        $this->assertFalse((bool) $staff->is_admin);

        $templateTypes = count(config('ivs.default_templates'));
        $this->assertSame($templateTypes, EmailTemplate::where('user_id', $admin->id)->count());
        $this->assertSame($templateTypes, EmailTemplate::where('user_id', $staff->id)->count());

        $shared = Department::whereNotNull('share_token')->get();
        $this->assertCount(2, $shared);
        $locked = $shared->whereNotNull('share_passphrase_hash')->sole();
        $this->assertTrue(Hash::check(DemoDataSeeder::SHARE_PASSPHRASE, $locked->share_passphrase_hash));
        $this->assertTrue($locked->share_expires_on->isFuture());
        $this->assertFalse($locked->shareLinkExpired());
        $this->assertGreaterThanOrEqual(8, strlen(DemoDataSeeder::SHARE_PASSPHRASE));

        $open = $shared->whereNull('share_passphrase_hash')->sole();
        $this->get(route('share.show', $open->share_token))->assertOk()->assertSee($open->name);
    }

    public function test_prints_logins_and_share_urls(): void
    {
        $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
            ->expectsOutputToContain('Admin:  admin@example.com / password')
            ->expectsOutputToContain('Staff:  staff@example.com / password')
            ->expectsOutputToContain('/o/')
            ->assertSuccessful();
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            // Called directly: db:seed's own production confirmation prompt
            // would otherwise stop us before the seeder's guard is reached.
            $this->app->make(DemoDataSeeder::class)->run();
            $this->fail('DemoDataSeeder ran in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('refused', $e->getMessage());
            $this->assertStringContainsString('production', $e->getMessage());
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, Volunteer::count());
    }

    public function test_refuses_to_run_on_a_database_that_already_has_data(): void
    {
        Congregation::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('migrate:fresh');

        $this->seed(DemoDataSeeder::class);
    }
}
