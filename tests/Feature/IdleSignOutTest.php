<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-112: no "Remember me", 20-minute idle sign-out with a warning, no-store on signed-in pages. */
class IdleSignOutTest extends TestCase
{
    use RefreshDatabase;

    // --- Remember me removed ---

    public function test_the_login_form_has_no_remember_me(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('Remember me')
            ->assertDontSee('name="remember"', false);
    }

    public function test_a_posted_remember_field_sets_no_remember_cookie(): void
    {
        $user = User::factory()->create();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])
            ->assertRedirect('/home')
            ->assertCookieMissing(auth()->guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_migration_clears_remember_tokens_so_old_cookies_stop_working(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['remember_token' => 'old-400-day-token'])->save();
        $recaller = auth()->guard()->getRecallerName();
        $cookie = $user->id.'|old-400-day-token|'.$user->getAuthPassword();

        // Before: the old cookie signs in by itself (proves the cookie is right).
        $this->withCookie($recaller, $cookie)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->forgetSignIn();

        (require database_path('migrations/2026_12_26_120000_clear_remember_tokens.php'))->up();

        $this->assertNull($user->refresh()->remember_token);
        $this->withCookie($recaller, $cookie)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // --- Idle lifetime ---

    public function test_the_session_lifetime_defaults_to_20_minutes(): void
    {
        $this->assertSame(20, config('session.lifetime'));
    }

    public function test_a_session_ends_after_20_idle_minutes_and_not_before(): void
    {
        $user = User::factory()->create();
        $sessionCookie = $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/home')
            ->getCookie(config('session.cookie'))->getValue();

        $this->travel(19)->minutes();
        $this->forgetSignIn();
        $this->withCookie(config('session.cookie'), $sessionCookie)->get(route('dashboard'))->assertOk();

        // That visit started the 20 minutes again.
        $this->travel(19)->minutes();
        $this->forgetSignIn();
        $this->withCookie(config('session.cookie'), $sessionCookie)->get(route('dashboard'))->assertOk();

        $this->travel(21)->minutes();
        $this->forgetSignIn();
        $this->withCookie(config('session.cookie'), $sessionCookie)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_keep_alive_answers_signed_in_users_and_refuses_guests(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('session.keep-alive'))->assertNoContent();

        auth()->logout();
        $this->postJson(route('session.keep-alive'))->assertUnauthorized();
    }

    // --- Warning dialog and login notice ---

    public function test_signed_in_pages_carry_the_warning_dialog_with_the_server_lifetime(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<dialog id="idle-timeout" aria-labelledby="idle-timeout-title"[^>]*role="alertdialog"[^>]*aria-describedby="idle-timeout-message"/', $html);
        $this->assertStringContainsString('data-lifetime="1200"', $html);
        $this->assertStringContainsString('data-warn="120"', $html);
        $this->assertStringContainsString('data-keep-alive-url="'.route('session.keep-alive').'"', $html);
        $this->assertStringContainsString('data-login-url="'.e(route('login', ['signed_out' => 'idle'])).'"', $html);
        $this->assertStringContainsString("For your security, you'll be signed out <span data-idle-deadline>in 2 minutes</span> because there's been no activity. Anything you haven't saved will be lost.", $html);
        $this->assertStringContainsString('data-signed-out-url="'.route('login').'"', $html);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*data-idle-stay="data-idle-stay"[^>]*autofocus[^>]*>\s*Stay signed in\s*<\/button>/', $html);
        // Sign out now: a plain button for the JS (a POST with the CSRF token), not a GET link; no autofocus.
        $this->assertMatchesRegularExpression('/<button type="button"(?![^>]*autofocus)[^>]*data-idle-signout="data-idle-signout"[^>]*>\s*Sign out now\s*<\/button>/', $html);
    }

    public function test_the_warning_follows_a_shorter_lifetime(): void
    {
        config(['session.lifetime' => 1]);
        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->getContent();

        $this->assertStringContainsString('data-lifetime="60"', $html);
        $this->assertStringContainsString('data-warn="30"', $html);
        $this->assertStringContainsString('signed out <span data-idle-deadline>in 30 seconds</span>', $html);
    }

    public function test_guest_pages_have_no_warning_dialog(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('idle-timeout', false);
    }

    public function test_the_login_page_explains_an_idle_sign_out(): void
    {
        $html = $this->get(route('login', ['signed_out' => 'idle']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div\s+role="status"[^>]*id="signed-out-notice"/', $html);
        $this->assertStringContainsString('You were signed out after 20 minutes of no activity.', $html);
        $this->assertMatchesRegularExpression('/<input type="email" id="email" name="email"[^>]*aria-describedby="signed-out-notice"/', $html);

        $plain = $this->get(route('login', ['signed_out' => 'other']))->getContent();
        $this->assertStringNotContainsString('signed-out-notice', $plain);
    }

    // --- no-store ---

    public function test_signed_in_pages_are_not_stored_by_the_browser(): void
    {
        $user = User::factory()->create();

        foreach ([route('dashboard'), route('volunteers.index'), route('profile.edit')] as $url) {
            $response = $this->actingAs($user)->get($url)->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $url);
            $this->assertSame('no-cache', $response->headers->get('Pragma'), $url);
        }

        $logout = $this->actingAs($user)->post(route('logout'));
        $this->assertStringContainsString('no-store', $logout->headers->get('Cache-Control'));
    }

    public function test_the_sign_in_response_is_not_stored_either(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    /** As if the next request came from the browser: no signed-in user or session data in memory. */
    private function forgetSignIn(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();
    }
}
