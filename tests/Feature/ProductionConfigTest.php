<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T-008: production URLs are always https.
 * T-079: outside local/testing, absolute URLs use APP_URL, never a forged Host header.
 */
class ProductionConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_urls_use_https_in_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', url('/login'));
        $this->assertStringStartsWith('https://', route('password.request'));
    }

    public function test_urls_keep_the_request_scheme_outside_production(): void
    {
        $this->assertSame('testing', $this->app->environment());

        $this->assertStringStartsWith('http://', url('/login'));
    }

    private function bootAsProduction(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://vs.example.org']);
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_a_forged_host_cannot_change_the_reset_link(): void
    {
        $this->bootAsProduction();
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        // CSRF is enforced outside "testing", so send a real token.
        $this->withSession(['_token' => 'csrf-token'])
            ->post('https://evil.example/password/email', ['_token' => 'csrf-token', 'email' => 'known@example.com'], ['Host' => 'evil.example'])
            ->assertRedirect();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $link = $notification->toMail($user)->actionUrl;
            $this->assertStringStartsWith('https://vs.example.org/password/reset/', $link);
            $this->assertStringNotContainsString('evil.example', $link);

            return true;
        });
    }

    public function test_a_forged_host_cannot_change_redirects_or_the_share_link(): void
    {
        $this->bootAsProduction();
        config(['ivs.two_factor.required' => 'off']);

        // Redirect to sign in.
        $this->get('https://evil.example/', ['Host' => 'evil.example'])
            ->assertRedirect('https://vs.example.org/login');

        // The share link staff copy into emails.
        $token = Str::random(40);
        $department = Department::factory()->create(['share_token' => $token]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get("https://evil.example/departments/{$department->id}/edit", ['Host' => 'evil.example'])
            ->assertOk()
            ->assertSee("https://vs.example.org/o/{$token}", false)
            ->assertDontSee('evil.example', false);
    }

    public function test_local_development_keeps_the_request_host(): void
    {
        $this->app['env'] = 'local';
        config(['app.url' => 'http://127.0.0.1:8000']);
        (new AppServiceProvider($this->app))->boot();

        $this->get('http://localhost:8790/')->assertRedirect('http://localhost:8790/login');
    }
}
