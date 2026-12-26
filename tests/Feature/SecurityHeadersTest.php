<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Audit F-01: security headers on every kind of page. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function assertSecurityHeaders(TestResponse $response, string $referrerPolicy = 'same-origin'): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', $referrerPolicy)
            ->assertHeaderMissing('Strict-Transport-Security');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'(;|$)/", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('fonts.bunny.net', $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);
    }

    /** The inline theme script must carry the same nonce as the header. */
    private function assertInlineScriptsUseNonce(TestResponse $response, bool $expectScripts = true): void
    {
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $response->headers->get('Content-Security-Policy'), $m);
        $html = $response->getContent();

        preg_match_all('/<script\b[^>]*>/', $html, $tags);
        $expectScripts ? $this->assertNotEmpty($tags[0]) : $this->assertEmpty($tags[0]);
        foreach ($tags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$m[1].'"', $tag, 'Every <script> tag needs the CSP nonce.');
        }
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html, 'Inline event handlers are blocked by the CSP.');
    }

    public function test_auth_pages_have_security_headers(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $this->assertSecurityHeaders($response);
        $this->assertInlineScriptsUseNonce($response);
    }

    public function test_app_pages_have_security_headers(): void
    {
        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertSecurityHeaders($response);
        $this->assertInlineScriptsUseNonce($response);
    }

    public function test_share_pages_never_send_a_referrer(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('t', 48), 'share_token_created_at' => now()]);

        $response = $this->get(route('share.show', $department->share_token))->assertOk();

        $this->assertSecurityHeaders($response, 'no-referrer');
        // The public layout is light-only (T-039/T-048): no theme script. Its only script is
        // the list/table toggle module (T-095), and it carries the nonce.
        $this->assertInlineScriptsUseNonce($response);
        $this->assertSame(1, preg_match_all('/<script\b/', $response->getContent()));
    }

    public function test_redirects_and_404s_also_get_headers(): void
    {
        $this->assertSecurityHeaders($this->get(route('dashboard'))->assertRedirect());
        $this->assertSecurityHeaders($this->get('/o/does-not-exist')->assertNotFound(), 'no-referrer');
    }

    public function test_nonce_changes_per_request(): void
    {
        $first = $this->get(route('login'))->headers->get('Content-Security-Policy');
        $second = $this->get(route('login'))->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }

    public function test_hsts_only_in_production_over_https(): void
    {
        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');

        $this->app['env'] = 'production';
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
