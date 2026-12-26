<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** T-112 (Q-041, T-109 L-3/L-4): share unlocks are their own cookie, idle-limited, tied to the passphrase. */
class ShareUnlockTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'unlockToken123';

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        $this->department = Department::factory()->create([
            'share_token' => self::TOKEN,
            'share_passphrase_hash' => Hash::make('open sesame'),
        ]);
        Volunteer::factory()->create(['first_name' => 'Hidden', 'last_name' => 'Person'])
            ->departments()->attach($this->department);
    }

    private function unlock(string $token = self::TOKEN): string
    {
        $response = $this->post(route('share.unlock', $token), ['passphrase' => 'open sesame'])
            ->assertRedirect(route('share.show', $token));

        return $response->getCookie('share_unlock')->getValue();
    }

    private function visit(string $cookie, string $token = self::TOKEN): TestResponse
    {
        return $this->withCookie('share_unlock', $cookie)->get(route('share.show', $token));
    }

    public function test_the_unlock_cookie_is_scoped_to_the_link_and_lasts_the_configured_minutes(): void
    {
        config(['ivs.share_unlock_lifetime' => 20]);

        $cookie = $this->post(route('share.unlock', self::TOKEN), ['passphrase' => 'open sesame'])
            ->getCookie('share_unlock', false);

        $this->assertSame('/o/'.self::TOKEN, $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertEqualsWithDelta(now()->addMinutes(20)->getTimestamp(), $cookie->getExpiresTime(), 2);
        // Encrypted: the passphrase version isn't readable or forgeable.
        $this->assertStringNotContainsString('"v"', $cookie->getValue());
    }

    public function test_the_unlock_does_not_use_the_staff_session(): void
    {
        $cookie = $this->unlock();

        $this->assertSame([], array_filter(array_keys(session()->all()), fn ($key) => str_starts_with($key, 'share_')));
        $this->visit($cookie)->assertOk()->assertSee('Hidden Person');
    }

    public function test_it_stays_unlocked_within_the_idle_time_and_each_visit_starts_it_again(): void
    {
        config(['ivs.share_unlock_lifetime' => 20]);
        $cookie = $this->unlock();

        $this->travel(19)->minutes();
        $response = $this->visit($cookie)->assertOk()->assertSee('Hidden Person');
        $cookie = $response->getCookie('share_unlock')->getValue();

        $this->travel(19)->minutes(); // 38 minutes after unlocking, 19 after the last visit
        $this->visit($cookie)->assertOk()->assertSee('Hidden Person');
    }

    public function test_it_locks_again_after_the_idle_time(): void
    {
        config(['ivs.share_unlock_lifetime' => 20]);
        $cookie = $this->unlock();

        $this->travel(21)->minutes();
        $this->visit($cookie)->assertOk()->assertSee('Enter passphrase')->assertDontSee('Hidden Person')
            ->assertCookieExpired('share_unlock');
    }

    public function test_the_idle_time_follows_share_unlock_lifetime_not_the_session_lifetime(): void
    {
        config(['ivs.share_unlock_lifetime' => 45, 'session.lifetime' => 20]);
        $cookie = $this->unlock();

        $this->travel(44)->minutes();
        $this->visit($cookie)->assertOk()->assertSee('Hidden Person');
    }

    public function test_it_outlives_a_staff_sign_out(): void
    {
        $user = User::factory()->create();
        $cookie = $this->unlock();

        $this->actingAs($user)->post(route('logout'));
        $this->assertGuest();

        $this->visit($cookie)->assertOk()->assertSee('Hidden Person');
    }

    public function test_changing_the_passphrase_locks_earlier_unlocks(): void
    {
        $cookie = $this->unlock();
        $this->visit($cookie)->assertSee('Hidden Person');

        // Even setting the same passphrase again counts as a change (new hash).
        $this->department->update(['share_passphrase_hash' => Hash::make('open sesame')]);

        $this->visit($cookie)->assertOk()->assertSee('Enter passphrase')->assertDontSee('Hidden Person');
    }

    public function test_changing_the_passphrase_through_the_settings_form_locks_earlier_unlocks(): void
    {
        $cookie = $this->unlock();
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $this->department), ['passphrase' => 'a new passphrase'])
            ->assertSessionHasNoErrors();
        auth()->logout();

        $this->visit($cookie)->assertSee('Enter passphrase')->assertDontSee('Hidden Person');
    }

    public function test_rotating_the_link_locks_earlier_unlocks(): void
    {
        $cookie = $this->unlock();

        // Even if someone kept the old cookie and the new token leaked, the cookie names the old link.
        $this->department->update(['share_token' => 'rotatedToken456']);

        $this->visit($cookie, 'rotatedToken456')->assertOk()->assertSee('Enter passphrase')->assertDontSee('Hidden Person');
    }

    public function test_a_forged_or_other_links_cookie_does_not_unlock(): void
    {
        $other = Department::factory()->create(['share_token' => 'otherToken789', 'share_passphrase_hash' => Hash::make('open sesame')]);
        $otherCookie = $this->unlock('otherToken789');

        $this->visit($otherCookie)->assertSee('Enter passphrase');
        $this->visit('{"v":"x","at":'.now()->getTimestamp().'}')->assertSee('Enter passphrase');
        $this->visit('not json')->assertSee('Enter passphrase');
        $this->assertNotNull($other);
    }

    public function test_unlocked_and_open_share_pages_are_not_stored(): void
    {
        $cookie = $this->unlock();
        $response = $this->visit($cookie)->assertSee('Hidden Person');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));

        Department::factory()->create(['share_token' => 'openToken']);
        $open = $this->get(route('share.show', 'openToken'))->assertOk();
        $this->assertStringContainsString('no-store', $open->headers->get('Cache-Control'));
    }

    public function test_the_unlock_page_says_it_locks_again_after_the_configured_minutes(): void
    {
        config(['ivs.share_unlock_lifetime' => 45]);

        $this->get(route('share.show', self::TOKEN))->assertOk()
            ->assertSee('This shared page is protected. For privacy, it locks again after 45 minutes without use.')
            ->assertDontSee('passphrase-changed', false);
    }

    public function test_an_old_unlock_after_a_passphrase_change_says_the_passphrase_changed(): void
    {
        $cookie = $this->unlock();
        $this->department->update(['share_passphrase_hash' => Hash::make('a new passphrase')]);

        $html = $this->visit($cookie)->assertOk()->getContent();
        $this->assertStringContainsString('The passphrase for this page has changed. Ask the person who shared it with you for the new one.', $html);
        $this->assertMatchesRegularExpression('/<input type="password" id="passphrase" name="passphrase"[^>]*aria-describedby="passphrase-changed"/', $html);
    }

    public function test_an_expired_unlock_does_not_claim_the_passphrase_changed(): void
    {
        $cookie = $this->unlock();
        $this->department->update(['share_passphrase_hash' => Hash::make('a new passphrase')]);
        $this->travel(21)->minutes();

        $this->visit($cookie)->assertOk()->assertSee('Enter passphrase')->assertDontSee('has changed');
    }

    public function test_staff_are_told_a_new_passphrase_locks_out_earlier_viewers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('departments.edit', $this->department))->assertOk()
            ->assertSee('Changing it locks the page for anyone using the old passphrase.');

        $this->actingAs($user)->put(route('departments.share.update', $this->department), ['passphrase' => 'a new passphrase'])
            ->assertSessionHas('status', 'Passphrase changed. Anyone viewing the page will need the new one.');

        $fresh = Department::factory()->create(['share_token' => 'freshToken']);
        $this->actingAs($user)->put(route('departments.share.update', $fresh), ['passphrase' => 'first passphrase'])
            ->assertSessionHas('status', 'Passphrase set.');
    }
}
