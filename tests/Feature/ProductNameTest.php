<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SignInSecurityChanged;
use App\Providers\AppServiceProvider;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-002 / A-29 / T-062: the app is always "VS Connect", from one hard-coded source
 * (config ivs.tool_name). It used to be a setting; a leftover tool_name row is ignored
 * and removed by a migration.
 */
class ProductNameTest extends TestCase
{
    use RefreshDatabase;

    private function rebootAppServiceProvider(): void
    {
        (new AppServiceProvider($this->app))->boot();
    }

    /** A row from before T-062, as an old install would have it. */
    private function leftoverToolNameRow(): void
    {
        Setting::set('tool_name', 'Hall Desk');
    }

    public function test_the_name_is_a_plain_config_constant_not_a_setting(): void
    {
        $this->assertSame('VS Connect', config('ivs.tool_name'));
        $this->assertArrayNotHasKey('tool_name', config('ivs.default_settings'));
        $this->assertFalse(method_exists(Setting::class, 'toolName'));
    }

    public function test_migration_removes_a_stored_tool_name(): void
    {
        $this->leftoverToolNameRow();
        Setting::set('timezone', 'Europe/Berlin');

        $migration = require database_path('migrations/2026_12_13_120000_remove_tool_name_setting.php');
        $migration->up();

        $this->assertNull(Setting::find('tool_name'));
        $this->assertSame('Europe/Berlin', Setting::get('timezone'));

        $migration->down(); // a no-op, and must not fail
        $this->assertNull(Setting::find('tool_name'));
    }

    public function test_title_navbar_footer_and_about_show_vs_connect_despite_an_old_row(): void
    {
        $this->leftoverToolNameRow();

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>Emails – VS Connect</title>', $html);
        // Navbar brand, footer and About dialog (heading and text).
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'VS Connect'));
        $this->assertMatchesRegularExpression('/<dialog[^>]*id="modal-about".*VS Connect helps/s', $html);
        $this->assertStringNotContainsString('Hall Desk', $html);
        $this->assertStringNotContainsString('IVS Email Generator', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_the_public_share_page_shows_vs_connect_despite_an_old_row(): void
    {
        $this->leftoverToolNameRow();
        $department = Department::factory()->create(['share_token' => str_repeat('a', 48), 'share_token_created_at' => now()]);

        $html = $this->get(route('share.show', $department->share_token))->assertOk()->getContent();

        $this->assertStringContainsString('VS Connect</title>', $html);
        $this->assertMatchesRegularExpression('/font-extrabold[^"]*">VS Connect<\/span>/', $html); // the logo (T-095)
        $this->assertStringNotContainsString('Hall Desk', $html);
    }

    public function test_app_and_mail_from_name_are_vs_connect_despite_an_old_row(): void
    {
        config(['app.name' => 'Laravel', 'mail.from.name' => 'Laravel']);
        $this->leftoverToolNameRow();

        $this->rebootAppServiceProvider();

        $this->assertSame('VS Connect', config('app.name'));
        $this->assertSame('VS Connect', config('mail.from.name'));
    }

    public function test_an_explicit_mail_from_name_is_kept(): void
    {
        config(['app.name' => 'VS Connect', 'mail.from.name' => 'Volunteer Desk']);

        $this->rebootAppServiceProvider();

        $this->assertSame('Volunteer Desk', config('mail.from.name'));
        $this->assertSame('VS Connect', config('app.name'));
    }

    public function test_security_emails_and_the_authenticator_issuer_say_vs_connect(): void
    {
        $this->leftoverToolNameRow();
        $mail = (new SignInSecurityChanged('enabled'))->toMail(User::factory()->create());
        $text = view($mail->view['text'], $mail->viewData)->render();

        $this->assertStringContainsString('for your VS Connect account on', $text);
        $this->assertStringContainsString('— VS Connect', $text);
        $this->assertStringNotContainsString('Hall Desk', $text);

        $this->assertSame('VS Connect', app(TwoFactor::class)->issuer());
    }
}
