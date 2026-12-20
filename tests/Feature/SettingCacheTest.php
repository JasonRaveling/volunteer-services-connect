<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** T-073 (F-16): settings are read once per request and refreshed when saved. */
class SettingCacheTest extends TestCase
{
    use RefreshDatabase;

    private function settingQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (str_contains($query->sql, '"settings"')) {
                $count++;
            }
        });
        $callback();

        return $count;
    }

    public function test_repeated_reads_use_one_query(): void
    {
        Setting::set('timezone', 'America/Chicago');
        Setting::set('time_format', 'm/d/Y');

        $queries = $this->settingQueries(function () {
            for ($i = 0; $i < 5; $i++) {
                $this->assertSame('America/Chicago', Setting::get('timezone'));
                $this->assertSame('m/d/Y', Setting::get('time_format'));
                $this->assertSame('fallback', Setting::get('missing', 'fallback'));
            }
        });

        $this->assertSame(1, $queries);
    }

    public function test_saving_or_deleting_a_setting_updates_the_cached_value(): void
    {
        Setting::set('timezone', 'America/Chicago');
        $this->assertSame('America/Chicago', Setting::get('timezone'));

        Setting::set('timezone', 'Europe/London');
        $this->assertSame('Europe/London', Setting::get('timezone'));

        Setting::create(['key' => 'brand_new', 'value' => 'yes']);
        $this->assertSame('yes', Setting::get('brand_new'));

        Setting::find('timezone')->delete();
        $this->assertSame('default', Setting::get('timezone', 'default'));
    }

    public function test_the_settings_page_shows_a_saved_value_at_once(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('settings.update'), [
            'timezone' => 'Asia/Tokyo',
            'time_format' => 'm/d/Y',
            'response_due_date' => '2026-05-15T10:00',
            'response_due_date_format' => 'j F',
        ])->assertRedirect(route('settings.edit'));

        $this->actingAs($admin)->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('<option value="Asia/Tokyo" selected', false);
        $this->assertSame('Asia/Tokyo', Setting::get('timezone'));
    }
}
