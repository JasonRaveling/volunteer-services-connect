<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_non_admins_cannot_access_settings(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get(route('settings.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('settings.update'))->assertForbidden();
    }

    public function test_admin_can_view_the_settings_page(): void
    {
        Setting::set('tool_name', 'Convention Tool');

        $this->actingAs($this->admin())->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Convention Tool')
            ->assertSee('America/Chicago'); // a timezone option is rendered
    }

    public function test_admin_can_update_settings(): void
    {
        $this->actingAs($this->admin())->put(route('settings.update'), [
            'tool_name' => 'New Name',
            'timezone' => 'America/New_York',
            'time_format' => 'm/d/Y',
            'response_due_date' => '2026-05-15T10:00',
        ])->assertRedirect(route('settings.edit'));

        $this->assertSame('New Name', Setting::get('tool_name'));
        $this->assertSame('America/New_York', Setting::get('timezone'));
        $this->assertSame('m/d/Y', Setting::get('time_format'));
        $this->assertSame('2026-05-15T10:00', Setting::get('response_due_date'));
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->admin())->from(route('settings.edit'))->put(route('settings.update'), [
            'tool_name' => '',
            'timezone' => 'Not/AZone',
            'time_format' => 'totally-made-up',
            'response_due_date' => 'not-a-date',
        ])->assertSessionHasErrors(['tool_name', 'timezone', 'time_format', 'response_due_date']);
    }

    public function test_tool_name_is_shown_in_the_navbar(): void
    {
        Setting::set('tool_name', 'Branded App');

        $this->actingAs($this->admin())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Branded App');
    }

    public function test_time_format_setting_drives_the_volunteer_updated_column(): void
    {
        $volunteer = Volunteer::factory()->create(['status' => 'waiting']);
        $volunteer->update(['status' => 'approved']); // stamps status_updated_at

        Setting::set('time_format', 'Y-m-d');
        $expected = $volunteer->status_updated_at
            ->timezone(Setting::get('timezone', config('ivs.default_settings.timezone')))
            ->format('Y-m-d');

        $this->actingAs($this->admin())->get(route('volunteers.index'))
            ->assertOk()
            ->assertSee($expected);
    }
}
