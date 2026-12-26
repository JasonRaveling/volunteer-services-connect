<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Totp;
use Tests\TestCase;

/** T-117 (spec T-116): a default two-factor method on the profile; the challenge opens on it. */
class DefaultTwoFactorMethodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:15'));
        Notification::fake();
    }

    private function user(bool $app = true, int $keys = 1, ?string $default = null): User
    {
        $user = User::factory()->create();
        if ($app) {
            $tfa = app(TwoFactor::class);
            $tfa->pendingSecret($user);
            $tfa->confirm($user, $tfa->currentStep() - 5);
        }
        for ($i = 0; $i < $keys; $i++) {
            $user->passkeys()->create(['name' => 'Key '.($i + 1), 'credential_id' => Str::random(32), 'credential' => ['note' => 'placeholder']]);
        }
        $user->forceFill(['two_factor_default' => $default])->save();

        return $user->fresh();
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    private function challenge(User $user, array $query = [])
    {
        auth()->logout();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));

        return $this->get(route('two-factor.challenge', $query))->assertOk();
    }

    // --- Profile ---

    public function test_the_setting_shows_only_with_both_an_app_and_a_key(): void
    {
        $html = $this->actingAs($this->user())->get(route('profile.edit'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<fieldset[^>]*aria-describedby="tfa-default-help"[^>]*>\s*<legend[^>]*><h3[^>]*>Default sign-in method<\/h3><\/legend>/', $html);
        $this->assertStringContainsString("We'll ask for this first when you sign in. You can still choose another way on the sign-in page.", $html);
        $this->assertStringContainsString('Save default method', $html);

        foreach ([$this->user(app: true, keys: 0), $this->user(app: false, keys: 2), User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertDontSee('Default sign-in method');
        }
    }

    public function test_the_checked_radio_is_the_effective_default(): void
    {
        $checked = fn (User $user) => preg_match('/<input type="radio" id="tfa-default-(app|key)" name="two_factor_default" value="\1" checked/', $this->actingAs($user)->get(route('profile.edit'))->getContent(), $m) ? $m[1] : null;

        $this->assertSame('app', $checked($this->user()));
        $this->assertSame('key', $checked($this->user(default: 'key')));
        $this->assertSame('app', $checked($this->user(default: 'app')));
    }

    public function test_saving_the_default(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put(route('profile.two-factor.default.update'), ['two_factor_default' => 'key'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'Your default sign-in method is now your security key.');
        $this->assertSame('key', $user->refresh()->two_factor_default);

        $this->actingAs($user)->put(route('profile.two-factor.default.update'), ['two_factor_default' => 'app'])
            ->assertSessionHas('status', 'Your default sign-in method is now your authenticator app.');
        $this->assertSame('app', $user->refresh()->two_factor_default);
    }

    public function test_only_a_set_up_method_and_a_known_value_are_accepted(): void
    {
        $keysOnly = $this->user(app: false, keys: 1);
        $this->actingAs($keysOnly)->from(route('profile.edit'))->put(route('profile.two-factor.default.update'), ['two_factor_default' => 'app'])
            ->assertSessionHasErrors(['two_factor_default' => 'Set up that method before making it your default.']);
        $this->assertNull($keysOnly->refresh()->two_factor_default);

        $user = $this->user();
        foreach ([null, 'recovery', ['key']] as $value) {
            $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.two-factor.default.update'), ['two_factor_default' => $value])
                ->assertSessionHasErrors(['two_factor_default' => 'Choose a default sign-in method.']);
        }
        $this->assertNull($user->refresh()->two_factor_default);
    }

    public function test_the_error_is_tied_to_the_group_and_the_summary_links_to_the_first_radio(): void
    {
        $user = $this->user();
        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.two-factor.default.update'), []);
        $html = $this->actingAs($user)->get(route('profile.edit'))->getContent();

        $this->assertStringContainsString('aria-describedby="tfa-default-help tfa-default-error"', $html);
        $this->assertMatchesRegularExpression('/<p id="tfa-default-error"[^>]*>Choose a default sign-in method\.<\/p>/', $html);
        $this->assertStringContainsString('href="#tfa-default-app"', $html);
    }

    public function test_guests_cannot_change_it(): void
    {
        $this->put(route('profile.two-factor.default.update'), ['two_factor_default' => 'key'])->assertRedirect(route('login'));
    }

    // --- Fallbacks when a method goes ---

    public function test_removing_the_default_app_clears_it_and_says_so(): void
    {
        $user = $this->user(default: 'app');

        $this->confirmed($user)->delete(route('profile.two-factor.app.destroy'))
            ->assertSessionHas('status', "Authenticator app removed. You'll now be asked for your security key when you sign in.");
        $this->assertNull($user->refresh()->two_factor_default);
    }

    public function test_removing_the_app_when_the_key_is_default_keeps_it(): void
    {
        $user = $this->user(default: 'key');

        $this->confirmed($user)->delete(route('profile.two-factor.app.destroy'))
            ->assertSessionHas('status', 'Authenticator app removed.');
        $this->assertSame('key', $user->refresh()->two_factor_default);
    }

    public function test_removing_the_last_default_key_clears_it_but_one_of_two_keeps_it(): void
    {
        $user = $this->user(keys: 2, default: 'key');
        [$first, $second] = $user->passkeys()->orderBy('id')->get()->all();

        $this->confirmed($user)->delete(route('profile.two-factor.keys.destroy', $first->id))
            ->assertSessionHas('status', "Security key 'Key 1' removed.");
        $this->assertSame('key', $user->refresh()->two_factor_default);

        $this->confirmed($user)->delete(route('profile.two-factor.keys.destroy', $second->id))
            ->assertSessionHas('status', "Security key 'Key 2' removed. You'll now be asked for your authenticator app when you sign in.");
        $this->assertNull($user->refresh()->two_factor_default);
    }

    public function test_turning_off_and_an_admin_reset_clear_it(): void
    {
        $user = $this->user(default: 'key');
        app(TwoFactor::class)->disable($user);
        $this->assertNull($user->refresh()->two_factor_default);

        $admin = User::factory()->create(['is_admin' => true]);
        $target = $this->user(default: 'key');
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->delete(route('users.two-factor.destroy', $target))->assertRedirect(route('users.edit', $target));
        $this->assertNull($target->refresh()->two_factor_default);
    }

    // --- The challenge ---

    public function test_the_challenge_opens_on_the_default_method(): void
    {
        $this->challenge($this->user(default: 'key'))->assertSee('data-webauthn="assert"', false)->assertDontSee('name="code"', false);
        $this->challenge($this->user(default: 'app'))->assertSee('name="code"', false)->assertDontSee('data-webauthn="assert"', false);
        $this->challenge($this->user())->assertSee('name="code"', false);
    }

    public function test_a_stale_default_falls_back_and_an_explicit_method_still_wins(): void
    {
        // Stored 'key' but no key any more (e.g. removed outside the profile): the app.
        $user = $this->user(keys: 0, default: 'key');
        $this->challenge($user)->assertSee('name="code"', false);

        $this->challenge($this->user(default: 'key'), ['method' => 'app'])->assertSee('name="code"', false);
        $this->challenge($this->user(default: 'key'), ['method' => 'recovery'])->assertSee('name="recovery_code"', false);
    }

    public function test_a_wrong_app_code_for_a_key_default_user_stays_on_the_app(): void
    {
        $user = $this->user(default: 'key');
        $this->challenge($user, ['method' => 'app']);
        $wrong = Totp::code($user->two_factor_secret) === '000000' ? '111111' : '000000';

        $this->post(route('two-factor.verify'), ['method' => 'app', 'code' => $wrong])
            ->assertRedirect(route('two-factor.challenge', ['method' => 'app']));
    }

    public function test_the_default_never_skips_the_second_step(): void
    {
        $user = $this->user(default: 'key');
        $this->challenge($user);
        $this->assertGuest();

        // An empty "credential" post doesn't sign in.
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => ''])->assertSessionHasErrors('credential');
        $this->assertGuest();
    }

    public function test_auto_start_only_on_a_fresh_arrival_at_the_key_step(): void
    {
        $intro = 'Your browser will ask for your security key or passkey. If nothing appears, select Use security key.';

        $this->challenge($this->user(default: 'key'))->assertSee('data-webauthn-autostart="once"', false)->assertSee($intro);
        // Chosen from "Other ways".
        $this->challenge($this->user(), ['method' => 'key'])->assertSee('data-webauthn-autostart="once"', false);

        // After a failed try: no auto-start, the normal intro and the error.
        $user = $this->user(default: 'key');
        $this->challenge($user);
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => '{"id":"x"}']);
        $this->get(route('two-factor.challenge', ['method' => 'key']))->assertOk()
            ->assertDontSee('data-webauthn-autostart', false)
            ->assertSee('Use your security key or passkey to finish signing in.')
            ->assertDontSee($intro);

        // Never for the app or recovery codes.
        $this->challenge($this->user())->assertDontSee('data-webauthn-autostart', false);
        $this->challenge($this->user(default: 'key'), ['method' => 'recovery'])->assertDontSee('data-webauthn-autostart', false);
    }

    public function test_no_auto_start_while_throttled(): void
    {
        $user = $this->user(default: 'key');
        $this->challenge($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => '{"id":"x"}']);
        }
        // A fresh arrival (no error flash) while still throttled.
        $this->get(route('two-factor.challenge', ['method' => 'key']));
        $this->get(route('two-factor.challenge', ['method' => 'key']))->assertOk()
            ->assertSee('Too many attempts.')
            ->assertDontSee('data-webauthn-autostart', false);
    }
}
