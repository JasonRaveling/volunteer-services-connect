<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\StaleFormRedirect;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** T-118: a guest form left open past the session gets a friendly notice instead of a 419. */
class StaleFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The test client skips the CSRF check unless asked: force it on, and send no
        // Sec-Fetch-Site (that header alone would pass the check, as in real browsers).
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /** A POST with a token from an expired session, from an attacker-looking Referer. */
    private function stalePost(string $url, array $data)
    {
        return $this->withHeader('Referer', 'https://evil.example/phish')
            ->post($url, $data + ['_token' => 'token-from-an-expired-session']);
    }

    public function test_a_stale_login_goes_back_to_login_with_the_notice_and_the_email_only(): void
    {
        $user = User::factory()->create(['email' => 'desk@example.com']);
        Event::fake([Attempting::class]);

        $response = $this->stalePost(route('login'), ['email' => 'desk@example.com', 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas(StaleFormRedirect::SESSION_KEY, "This page was open too long, so you weren't signed in. Enter your email and password again.")
            ->assertSessionHasInput('email', 'desk@example.com')
            ->assertSessionMissing('_old_input.password');
        $this->assertStringNotContainsString('evil.example', $response->headers->get('Location'));

        $this->assertGuest();
        Event::assertNotDispatched(Attempting::class);

        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div\s+role="alert"[^>]*id="stale-form-notice"/', $html);
        $this->assertMatchesRegularExpression('/<input type="email" id="email" name="email"\s+value="desk@example.com"[^>]*aria-describedby="stale-form-notice"/', $html);
        $this->assertNotNull($user);
    }

    public function test_a_stale_forgot_password_request_sends_nothing(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'desk@example.com']);

        $this->stalePost(route('password.email'), ['email' => 'desk@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas(StaleFormRedirect::SESSION_KEY, 'This page was open too long, so nothing was sent. Please try again.')
            ->assertSessionHasInput('email', 'desk@example.com');
        $this->app->terminate();

        Notification::assertNothingSent();
        $this->assertMatchesRegularExpression('/id="stale-form-notice"/', $this->get(route('password.request'))->getContent());
    }

    public function test_a_stale_password_reset_changes_nothing_and_returns_to_the_same_link(): void
    {
        $user = User::factory()->create(['email' => 'desk@example.com']);
        $token = str_repeat('ab12', 16);

        $this->stalePost(route('password.update'), [
            'token' => $token, 'email' => 'desk@example.com',
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertRedirect(route('password.reset', ['token' => $token, 'email' => 'desk@example.com']))
            ->assertSessionHas(StaleFormRedirect::SESSION_KEY, "This page was open too long, so your password wasn't changed. Please try again.")
            ->assertSessionMissing('_old_input.password');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
        $this->assertMatchesRegularExpression('/id="stale-form-notice"/', $this->get(route('password.reset', ['token' => $token, 'email' => 'desk@example.com']))->getContent());
    }

    public function test_a_stale_reset_with_a_crafted_token_goes_to_forgot_password_not_elsewhere(): void
    {
        $this->stalePost(route('password.update'), ['token' => '//evil.example/x', 'email' => 'a@example.com', 'password' => 'x'])
            ->assertRedirect(route('password.request'));
    }

    public function test_a_stale_passphrase_form_is_not_checked_and_returns_to_the_share_page(): void
    {
        Department::factory()->create(['share_token' => 'staleToken1', 'share_passphrase_hash' => Hash::make('open sesame')]);

        $this->stalePost(route('share.unlock', 'staleToken1'), ['passphrase' => 'open sesame'])
            ->assertRedirect(route('share.show', 'staleToken1'))
            ->assertSessionHas(StaleFormRedirect::SESSION_KEY, "This page was open too long, so your passphrase wasn't checked. Enter it again.")
            ->assertCookieMissing('share_unlock')
            ->assertSessionMissing('_old_input');

        $html = $this->get(route('share.show', 'staleToken1'))->assertOk()->assertSee('Enter passphrase')->getContent();
        $this->assertMatchesRegularExpression('/<div\s+role="alert"[^>]*id="stale-form-notice"/', $html);
        $this->assertMatchesRegularExpression('/<input type="password" id="passphrase" name="passphrase"[^>]*aria-describedby="stale-form-notice"/', $html);
    }

    public function test_signed_in_forms_keep_the_419(): void
    {
        $this->actingAs(User::factory()->create())
            ->stalePost(route('profile.update'), ['_method' => 'PUT', 'name' => 'x', 'email' => 'x@example.com'])
            ->assertStatus(419);
    }

    public function test_other_guest_posts_and_json_requests_keep_the_419(): void
    {
        $this->stalePost(route('two-factor.verify'), ['code' => '123456'])->assertStatus(419);
        $this->withHeader('Accept', 'application/json')
            ->post(route('login'), ['email' => 'a@example.com', 'password' => 'x', '_token' => 'stale'])
            ->assertStatus(419);
    }

    public function test_a_valid_token_still_works_normally(): void
    {
        $user = User::factory()->create();
        $this->withSession(['_token' => 'good'])
            ->post(route('login'), ['email' => $user->email, 'password' => 'password', '_token' => 'good'])
            ->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
    }
}
