<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Totp;
use Tests\TestCase;

/** T-018: authenticator app, recovery codes, sign-in challenge, admin reset. */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private TwoFactor $tfa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:15'));
        $this->tfa = app(TwoFactor::class);
    }

    /** @return array{0: User, 1: list<string>} a user with 2FA on, and their recovery codes */
    private function userWithTwoFactor(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $this->tfa->pendingSecret($user);
        $codes = $this->tfa->confirm($user, $this->tfa->currentStep() - 5);

        return [$user->fresh(), $codes];
    }

    private function code(User $user, int $offset = 0): string
    {
        return Totp::code($user->two_factor_secret, $this->tfa->currentStep() + $offset);
    }

    private function passwordStep(User $user, bool $remember = false)
    {
        return $this->post(route('login'), array_filter([
            'email' => $user->email,
            'password' => 'password',
            'remember' => $remember ? 'on' : null,
        ]));
    }

    // --- Sign-in ---

    public function test_users_without_two_factor_sign_in_as_before(): void
    {
        $user = User::factory()->create();

        $this->passwordStep($user)->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_password_alone_does_not_sign_in_a_two_factor_user(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->passwordStep($user)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_wrong_password_never_reaches_the_challenge(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->from(route('login'))->post(route('login'), ['email' => $user->email, 'password' => 'nope'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_the_challenge_page_is_accessible_and_masks_the_email(): void
    {
        [$user] = $this->userWithTwoFactor(['email' => 'sam@example.com']);
        $this->passwordStep($user);

        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertSee('>Two-factor sign-in</h1>', false)
            ->assertSee('Signing in as s***@example.com')
            ->assertSee('<label for="code" class="', false)
            ->assertSee('>6-digit code</label>', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertDontSee('maxlength', false)
            ->assertSee('Use a recovery code');
    }

    public function test_a_correct_code_signs_in_and_pasted_spaces_are_fine(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $code = $this->code($user);
        $this->post(route('two-factor.verify'), ['code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_codes_one_step_either_side_work_but_two_steps_do_not(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->assertNotNull($this->tfa->matchingStep($user->two_factor_secret, $this->code($user, -1)));
        $this->assertNotNull($this->tfa->matchingStep($user->two_factor_secret, $this->code($user, 1)));
        $this->assertNull($this->tfa->matchingStep($user->two_factor_secret, $this->code($user, -2)));
        $this->assertNull($this->tfa->matchingStep($user->two_factor_secret, $this->code($user, 2)));
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [$user] = $this->userWithTwoFactor();
        $code = $this->code($user);

        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), ['code' => $code])
            ->assertSessionHasErrors(['code' => 'That code was already used. Wait for the next code in your app and enter it.']);
        $this->assertGuest();
    }

    public function test_challenge_errors_use_the_exact_copy_and_are_wired_to_the_field(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $this->post(route('two-factor.verify'), ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Enter the 6-digit code from your authenticator app.']);
        $this->post(route('two-factor.verify'), ['code' => '12345'])
            ->assertSessionHasErrors(['code' => 'The code must be 6 digits.']);

        $wrong = $this->code($user) === '000000' ? '111111' : '000000';
        $this->post(route('two-factor.verify'), ['code' => $wrong])
            ->assertSessionHasErrors(['code' => 'That code didn\'t work. Try the newest code in your app.']);

        // (assertSessionHasErrors consumes the flash in tests, so render after a fresh failure.)
        $this->post(route('two-factor.verify'), ['code' => $wrong]);
        $this->get(route('two-factor.challenge'))
            ->assertSee('That code didn&#039;t work. Try the newest code in your app.', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="code-error"', false)
            ->assertSee('id="code-error"', false);
    }

    public function test_a_remember_field_never_sets_a_remember_cookie(): void
    {
        // "Remember me" was removed (T-112): a posted remember=on is ignored.
        [$user] = $this->userWithTwoFactor();
        $recaller = auth()->guard()->getRecallerName();

        $this->passwordStep($user, remember: true)->assertCookieMissing($recaller);

        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])
            ->assertCookieMissing($recaller);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_challenge_is_throttled_after_five_wrong_codes(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);
        $wrong = $this->code($user) === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => $wrong]);
        }

        // Even the right code waits now; the page states the wait once, with no countdown.
        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))
            ->assertSee('role="alert"', false)
            ->assertSeeInOrder(['Too many attempts. Wait', 'seconds, then try again.']);
    }

    public function test_ten_wrong_codes_end_the_pending_sign_in(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);
        $wrong = $this->code($user) === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 10; $i++) {
            $this->travel(61)->seconds(); // step past the per-minute limit
            $response = $this->post(route('two-factor.verify'), ['code' => $wrong]);
        }

        $response->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_a_pending_sign_in_expires_after_15_minutes(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $this->travel(16)->minutes();

        $this->get(route('two-factor.challenge'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', TwoFactorChallengeController::TIMED_OUT);
    }

    public function test_start_again_forgets_the_pending_sign_in(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $this->post(route('two-factor.cancel'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    // --- Recovery codes ---

    public function test_recovery_codes_follow_the_agreed_format(): void
    {
        [, $codes] = $this->userWithTwoFactor();

        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[a-hjkmnp-z2-9]{5}-[a-hjkmnp-z2-9]{5}$/', $code);
        }
    }

    public function test_recovery_codes_are_stored_hashed(): void
    {
        [$user, $codes] = $this->userWithTwoFactor();

        $stored = DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->all();
        $this->assertNotContains($codes[0], $stored);
        $this->assertContains(hash('sha256', strtoupper(str_replace('-', '', $codes[0]))), $stored);
    }

    public function test_a_recovery_code_signs_in_once_in_any_case_and_with_or_without_the_dash(): void
    {
        [$user, $codes] = $this->userWithTwoFactor();

        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), ['method' => 'recovery', 'recovery_code' => ' '.strtoupper(str_replace('-', '', $codes[0])).' '])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('recovery_codes_left', 9);
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertSee('You signed in with a recovery code. You have 9 left.');
        $this->post(route('logout'));

        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), ['method' => 'recovery', 'recovery_code' => $codes[0]])
            ->assertRedirect(route('two-factor.challenge', ['method' => 'recovery']))
            ->assertSessionHasErrors(['recovery_code' => 'That recovery code didn\'t work. Check for typos, or try another unused code.']);
        $this->assertGuest();
    }

    public function test_the_recovery_state_has_its_own_labelled_field(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $this->get(route('two-factor.challenge', ['method' => 'recovery']))
            ->assertSee('<label for="recovery_code" class="', false)
            ->assertSee('>Recovery code</label>', false)
            ->assertSee('It looks like abcde-fghjk.')
            ->assertSee('Use your authenticator app')
            ->assertSee('Ask an administrator to reset two-factor sign-in');

        $this->post(route('two-factor.verify'), ['method' => 'recovery', 'recovery_code' => ''])
            ->assertSessionHasErrors(['recovery_code' => 'Enter a recovery code.']);
    }

    // --- Setup ---

    public function test_setup_needs_the_password_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.two-factor.setup'))->assertRedirect(route('password.confirm'));
    }

    public function test_the_setup_page_offers_qr_text_key_and_link(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);

        $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('profile.two-factor.setup'))->assertOk();

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled());

        $response
            ->assertSee('alt="QR code for adding VS Connect to your authenticator app. If you can\'t scan it, use the setup key below."', false)
            ->assertSee(TwoFactor::groupKey($user->two_factor_secret))
            ->assertSee('data-copy-text="'.$user->two_factor_secret.'"', false)
            ->assertSee('otpauth://totp/', false)
            ->assertSee('role="status"', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('The code changes every 30 seconds. Any current code works.');

        $this->get(route('profile.two-factor.qr-code'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_confirming_setup_turns_it_on_shows_codes_once_and_ends_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $oldToken = $user->remember_token;
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('profile.two-factor.setup'));
        $user->refresh();

        $this->post(route('profile.two-factor.confirm'), ['code' => $this->code($user)])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertSame(10, $user->unusedRecoveryCodeCount());
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertNotSame($oldToken, $user->remember_token);

        $this->get(route('profile.two-factor.recovery-codes'))
            ->assertOk()
            ->assertSee('Save your recovery codes')
            ->assertSee("This is the only time we'll show them.", false)
            ->assertSee('data-file-name="vs-connect-recovery-codes.txt"', false);

        // Shown once: the next visit goes back to the profile.
        $this->get(route('profile.two-factor.recovery-codes'))->assertRedirect(route('profile.edit'));
    }

    public function test_setup_confirm_errors(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('profile.two-factor.setup'));

        $this->post(route('profile.two-factor.confirm'), ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Enter the 6-digit code from your authenticator app.']);
        $this->post(route('profile.two-factor.confirm'), ['code' => '12'])
            ->assertSessionHasErrors(['code' => 'The code must be 6 digits.']);
        $this->post(route('profile.two-factor.confirm'), ['code' => $this->code($user->fresh()) === '000000' ? '111111' : '000000'])
            ->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_active_secret_is_encrypted_and_its_qr_code_is_never_served_again(): void
    {
        [$user] = $this->userWithTwoFactor();

        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($user->two_factor_secret, $raw);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('profile.two-factor.qr-code'))->assertNotFound();
    }

    public function test_the_profile_section_shows_status_and_the_admin_hint(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create();

        $this->actingAs($admin)->get(route('profile.edit'))
            ->assertSee('<section aria-labelledby="tfa-heading"', false)
            ->assertSee('<h2 id="tfa-heading" class="', false)
            ->assertSee('>Two-factor sign-in</h2>', false)
            ->assertSeeInOrder(['Status:', 'bg-gray-100', 'Off', '</span>'], false)
            ->assertSee("You're an administrator. We recommend turning on two-factor sign-in.", false);

        $this->actingAs($staff)->get(route('profile.edit'))
            ->assertDontSee("You're an administrator", false);

        [$on] = $this->userWithTwoFactor();
        $this->actingAs($on)->get(route('profile.edit'))
            ->assertSeeInOrder(['Status:', 'bg-green-50', 'On', '</span>'], false)
            ->assertSee('10 of 10 recovery codes left.')
            ->assertSee('href="'.route('profile.two-factor.regenerate.confirm').'"', false);
    }

    public function test_regenerating_codes_replaces_the_old_ones(): void
    {
        [$user, $old] = $this->userWithTwoFactor();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.two-factor.regenerate'))
            ->assertRedirect(route('profile.two-factor.recovery-codes'));

        $this->get(route('profile.two-factor.recovery-codes'))->assertSee('Save your new recovery codes');

        $this->assertFalse($this->tfa->useRecoveryCode($user, $old[0]));
        $this->assertSame(10, $user->unusedRecoveryCodeCount());
    }

    public function test_regenerating_with_an_expired_confirmation_completes_after_the_password(): void
    {
        [$user, $old] = $this->userWithTwoFactor();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp]);

        // The profile button opens the GET page, which asks for the password first...
        $this->get(route('profile.two-factor.regenerate.confirm'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm'), ['password' => 'password'])
            ->assertRedirect(route('profile.two-factor.regenerate.confirm'));
        // ...then comes back to it, so the user can finish.
        $this->get(route('profile.two-factor.regenerate.confirm'))->assertOk()
            ->assertSee('You have 10 unused recovery codes now.')
            ->assertSee('Your old codes will stop working straight away');
        $this->post(route('profile.two-factor.regenerate'))->assertRedirect(route('profile.two-factor.recovery-codes'))
            ->assertSessionHas('status', 'New recovery codes created. Your old codes no longer work.');
        $this->assertFalse($this->tfa->useRecoveryCode($user, $old[0]));
    }

    public function test_a_stale_post_to_regenerate_goes_to_the_confirm_page_and_changes_nothing(): void
    {
        [$user, $old] = $this->userWithTwoFactor();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp])
            ->post(route('profile.two-factor.regenerate'))
            ->assertRedirect(route('profile.two-factor.regenerate.confirm'));

        $this->assertTrue($this->tfa->useRecoveryCode($user, $old[0]));
    }

    public function test_an_admin_reset_with_an_expired_confirmation_completes_after_the_password(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        [$user] = $this->userWithTwoFactor(['name' => 'Locked Out']);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp]);

        $this->delete(route('users.two-factor.destroy', $user))->assertRedirect(route('users.two-factor.reset', $user));
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->get(route('users.two-factor.reset', $user))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm'), ['password' => 'password'])
            ->assertRedirect(route('users.two-factor.reset', $user));
        $this->get(route('users.two-factor.reset', $user))->assertOk()->assertSee('Reset two-factor sign-in for Locked Out')
            ->assertSee('check with them in person or by phone.');
        $this->delete(route('users.two-factor.destroy', $user))
            ->assertSessionHas('status', 'Two-factor sign-in reset for Locked Out. Ask them to set it up again from their profile.');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_recovery_codes_have_no_lookalike_characters_and_old_l_codes_accept_1(): void
    {
        [$user, $codes] = $this->userWithTwoFactor();
        foreach ($codes as $code) {
            $this->assertDoesNotMatchRegularExpression('/[01lio]/', $code);
        }

        // A code from before the fix with an "l", typed with a "1".
        $user->recoveryCodes()->create(['code_hash' => TwoFactor::hashRecoveryCode('abcdl-fghjk')]);
        $this->assertTrue($this->tfa->useRecoveryCode($user, 'ABCD1-FGHJK'));
    }

    public function test_the_codes_list_keeps_list_semantics(): void
    {
        $user = User::factory()->create();
        $this->tfa->pendingSecret($user);
        $user->refresh();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.two-factor.confirm'), ['code' => Totp::code($user->two_factor_secret, $this->tfa->currentStep())])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
        $this->get(route('profile.two-factor.recovery-codes'))->assertSee('<ol id="recovery-codes" role="list"', false);
    }

    // --- Turning off ---

    public function test_turning_off_needs_the_password_and_a_code(): void
    {
        [$user, $codes] = $this->userWithTwoFactor();

        $this->actingAs($user)->get(route('profile.two-factor.disable'))->assertRedirect(route('password.confirm'));

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('profile.two-factor.disable'))->assertOk()
            ->assertSee('Code from your authenticator app, or a recovery code');

        $this->from(route('profile.two-factor.disable'))->delete(route('profile.two-factor.destroy'), ['code' => $this->code($user) === '000000' ? '111111' : '000000'])
            ->assertSessionHasErrors(['code' => 'That code didn\'t work. Enter a current code from your app or one of your unused recovery codes.']);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->delete(route('profile.two-factor.destroy'), ['code' => $codes[3]])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'Two-factor sign-in is off.');

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
        $this->assertSame(0, $user->recoveryCodes()->count());
    }

    public function test_turning_off_with_an_app_code_works_too(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('profile.two-factor.destroy'), ['code' => $this->code($user)])
            ->assertSessionHas('status', 'Two-factor sign-in is off.');
    }

    // --- Password reset ---

    public function test_a_password_reset_goes_to_the_challenge_and_keeps_two_factor_on(): void
    {
        [$user] = $this->userWithTwoFactor();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHas('status', 'Your password was changed. Enter your sign-in code to finish.');

        $this->assertGuest();
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_password_reset_without_two_factor_signs_in_as_before(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
    }

    // --- Admin ---

    public function test_the_users_list_shows_two_factor_status_as_text(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->userWithTwoFactor(['name' => 'Has Tfa']);

        $response = $this->actingAs($admin)->get(route('users.index'))
            ->assertSeeInOrder(['<th scope="col"', '>Two-factor</th>'], false)
            // Positioned so the visually hidden text can't widen the page at 320px (WCAG 1.4.10).
            ->assertSee('role="region" aria-labelledby="users-table-caption" tabindex="0"', false)
            ->assertSee('relative overflow-x-auto', false);
        // Text badges (not colour alone): green "On", grey "Off".
        $this->assertMatchesRegularExpression('/ring-green-600\/20[^>]*>\s*On\s*<\/span>/', $response->getContent());
        $this->assertMatchesRegularExpression('/ring-gray-500\/10[^>]*>\s*Off\s*<\/span>/', $response->getContent());
    }

    public function test_an_admin_can_reset_a_users_two_factor(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create(['is_admin' => true]);
        [$user] = $this->userWithTwoFactor(['name' => "Pat O'Brien"]);
        DB::table('sessions')->insert(['id' => 'pat-desk', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->get(route('users.edit', $user))
            ->assertSee('href="'.route('users.two-factor.reset', $user).'"', false);
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('users.two-factor.reset', $user))->assertOk()
            ->assertSee('>Reset two-factor sign-in for Pat O&#039;Brien</h1>', false);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('users.two-factor.destroy', $user))
            ->assertRedirect(route('users.edit', $user))
            ->assertSessionHas('status', "Two-factor sign-in reset for Pat O'Brien. Ask them to set it up again from their profile.");

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertSame(0, $user->recoveryCodes()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'pat-desk']);

        $entry = Activity::where('description', 'reset two-factor sign-in')->first();
        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->causer_id);
        $this->assertSame(User::class, $entry->subject_type);

        // Password only from now on.
        $this->post(route('logout'));
        $this->passwordStep($user)->assertRedirect('/home');
    }

    public function test_reset_needs_password_confirmation_and_admin_rights(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create();
        [$user] = $this->userWithTwoFactor();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('users.two-factor.destroy', $user))->assertForbidden();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => 0])
            ->get(route('users.two-factor.reset', $user))->assertRedirect(route('password.confirm'));
        $this->delete(route('users.two-factor.destroy', $user))->assertRedirect(route('users.two-factor.reset', $user));

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_admins_cannot_reset_their_own_two_factor_here(): void
    {
        [$admin] = $this->userWithTwoFactor(['is_admin' => true]);

        $this->actingAs($admin)->get(route('users.edit', $admin))
            ->assertDontSee('Reset two-factor sign-in</button>', false)
            ->assertSee('Manage your own two-factor sign-in on your');

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('users.two-factor.destroy', $admin))->assertForbidden();
    }

    public function test_a_reset_during_a_pending_sign_in_sends_the_user_back_to_the_password(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->passwordStep($user);

        $this->tfa->disable($user);

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_the_confirm_password_page_uses_the_agreed_copy(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('password.confirm'))
            ->assertSee('>Confirm your password</h1>', false)
            ->assertSee("We won't ask again for 15 minutes.", false);

        $this->assertSame(900, config('auth.password_timeout'));
    }
}
