<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_volunteer_relationships(): void
    {
        $congregation = Congregation::factory()->create();
        $deptA = Department::factory()->create();
        $deptB = Department::factory()->create();
        $deptA->overseers()->create(['name' => 'Bro A', 'email' => 'a@example.com']);

        $volunteer = Volunteer::factory()->for($congregation)->create();
        $volunteer->departments()->sync([$deptA->id, $deptB->id]);

        $this->assertSame($congregation->id, $volunteer->congregation->id);
        $this->assertCount(2, $volunteer->fresh()->departments);
        $this->assertTrue($congregation->volunteers->contains($volunteer));
        $this->assertSame('Bro A', $deptA->overseers->first()->name);
    }

    public function test_status_change_stamps_status_updated_at(): void
    {
        $volunteer = Volunteer::factory()->create(['status' => 'waiting']);
        $volunteer->forceFill(['status_updated_at' => now()->subYear()])->saveQuietly();

        $volunteer->update(['status' => 'approved']);
        $this->assertTrue($volunteer->fresh()->status_updated_at->isToday());

        // A non-status edit must not move the stamp.
        $volunteer->forceFill(['status_updated_at' => now()->subYear()])->saveQuietly();
        $volunteer->update(['notes_public' => 'note']);
        $this->assertFalse($volunteer->fresh()->status_updated_at->isToday());
    }

    public function test_seeder_creates_settings_admin_and_templates(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, Setting::count());
        $this->assertNull(Setting::find('tool_name')); // the name is config, not a setting (T-062)

        $admin = User::where('is_admin', true)->first();
        $this->assertNotNull($admin);
        $this->assertEqualsCanonicalizing(['boe', 'overseer'], $admin->emailTemplates->pluck('type')->all());
    }
}
