<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** T-073 (A-28): the "editing since" time uses the Settings timezone, not app.timezone. */
class EditLockTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_lock_time_is_shown_in_the_settings_timezone(): void
    {
        config(['app.timezone' => 'UTC']);
        Setting::set('timezone', 'America/New_York');
        Carbon::setTestNow(Carbon::parse('2026-12-01 15:30:00', 'UTC'));

        $department = Department::factory()->create();
        $this->actingAs(User::factory()->create(['name' => 'Holly Holder']))->get(route('departments.edit', $department))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('departments.edit', $department))
            ->assertOk()
            ->assertSee('has been editing this since')
            ->assertSee('10:30 am')
            ->assertDontSee('3:30 pm');
    }
}
