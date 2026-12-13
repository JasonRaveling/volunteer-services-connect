<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** D-002 / A-29: "VS Connect" everywhere, from one source (the Settings tool name). */
class ProductNameTest extends TestCase
{
    use RefreshDatabase;

    private function runRenameMigration(string $direction = 'up'): void
    {
        $migration = require database_path('migrations/2026_12_12_230000_rename_default_tool_name_to_vs_connect.php');
        $migration->{$direction}();
    }

    private function rebootAppServiceProvider(): void
    {
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_migration_renames_the_old_default_and_rolls_back(): void
    {
        Setting::set('tool_name', 'IVS Email Generator');

        $this->runRenameMigration();
        $this->assertSame('VS Connect', Setting::get('tool_name'));

        $this->runRenameMigration('down');
        $this->assertSame('IVS Email Generator', Setting::get('tool_name'));
    }

    public function test_migration_keeps_a_custom_tool_name(): void
    {
        Setting::set('tool_name', 'Hall Desk');

        $this->runRenameMigration();

        $this->assertSame('Hall Desk', Setting::get('tool_name'));
    }

    public function test_layout_shows_the_tool_name_in_title_navbar_footer_and_about(): void
    {
        Setting::set('tool_name', 'VS Connect');

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>Emails – VS Connect</title>', $html);
        // Navbar brand, footer and About modal.
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'VS Connect'));
        $this->assertStringNotContainsString('IVS Email Generator', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_app_and_mail_from_name_follow_the_tool_name(): void
    {
        config(['app.name' => 'Laravel', 'mail.from.name' => 'Laravel']);
        Setting::set('tool_name', 'Hall Desk');

        $this->rebootAppServiceProvider();

        $this->assertSame('Hall Desk', config('app.name'));
        $this->assertSame('Hall Desk', config('mail.from.name'));
    }

    public function test_an_explicit_mail_from_name_is_kept(): void
    {
        config(['app.name' => 'VS Connect', 'mail.from.name' => 'Volunteer Desk']);

        $this->rebootAppServiceProvider();

        $this->assertSame('Volunteer Desk', config('mail.from.name'));
    }

    public function test_falls_back_to_the_config_default_without_a_settings_row(): void
    {
        $this->assertSame('VS Connect', Setting::toolName());
    }
}
