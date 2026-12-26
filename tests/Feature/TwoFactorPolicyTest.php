<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SignInSecurityChanged;
use App\Support\TwoFactor;
use App\Support\TwoFactorPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Totp;
use Tests\TestCase;

/** T-020: admin set-up prompt, optional enforcement, security notice emails. */
class TwoFactorPolicyTest extends TestCase
{
    use RefreshDatabase;

    private TwoFactor $tfa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:15'));
        $this->tfa = app(TwoFactor::class);
    }

    /** @return array{0: User, 1: list<string>} */
    private function userWithTwoFactor(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $this->tfa->pendingSecret($user);
        $codes = $this->tfa->confirm($user, $this->tfa->currentStep() - 5);

        return [$user->fresh(), $codes];
    }

    private function confirmed(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    // --- Admin prompt ---

    public function test_admins_without_two_factor_see_the_prompt_on_the_dashboard_and_users_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        foreach ([route('dashboard'), route('users.index')] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertSee('<section aria-labelledby="tfa-prompt-heading"', false)
                ->assertSee('Protect your administrator account.')
                ->assertSee('<a href="'.route('profile.two-factor.start').'"', false)
                ->assertSee('Set up two-factor sign-in')
                ->assertSee('Not now');
        }

        $this->get(route('profile.edit'))->assertDontSee('tfa-prompt-heading', false);
    }

    public function test_staff_and_admins_with_two_factor_do_not_see_it(): void
    {
        $staff = User::factory()->create();
        [$admin] = $this->userWithTwoFactor(['is_admin' => true]);

        $this->actingAs($staff)->get(route('dashboard'))->assertDontSee('tfa-prompt-heading', false);
        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee('tfa-prompt-heading', false);
    }

    public function test_not_now_hides_the_prompt_for_30_days(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->from(route('dashboard'))
            ->post(route('profile.two-factor.prompt.dismiss'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', "OK. We'll remind you in 30 days.");

        $this->get(route('dashboard'))->assertDontSee('tfa-prompt-heading', false);

        $this->travel(29)->days();
        $this->get(route('dashboard'))->assertDontSee('tfa-prompt-heading', false);

        $this->travel(2)->days();
        $this->get(route('dashboard'))->assertSee('tfa-prompt-heading', false);
    }

    // --- Policy flag ---

    public function test_with_the_policy_off_nobody_is_forced(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertSame('off', config('ivs.two_factor.required'));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    /**
     * Loads config/ivs.php's policy as the app would with TWO_FACTOR_REQUIRED set to
     * $value (null = not set at all). phpunit.xml pins it to 'off' for the other tests.
     */
    private function policyFromEnv(?string $value): mixed
    {
        $saved = [getenv('TWO_FACTOR_REQUIRED'), $_ENV['TWO_FACTOR_REQUIRED'] ?? null, $_SERVER['TWO_FACTOR_REQUIRED'] ?? null];
        $set = function (string|false|null $env, ?string $e, ?string $s): void {
            putenv($env === false || $env === null ? 'TWO_FACTOR_REQUIRED' : "TWO_FACTOR_REQUIRED={$env}");
            if ($e === null) {
                unset($_ENV['TWO_FACTOR_REQUIRED']);
            } else {
                $_ENV['TWO_FACTOR_REQUIRED'] = $e;
            }
            if ($s === null) {
                unset($_SERVER['TWO_FACTOR_REQUIRED']);
            } else {
                $_SERVER['TWO_FACTOR_REQUIRED'] = $s;
            }
        };

        try {
            $set($value, $value, $value);
            $policy = (require config_path('ivs.php'))['two_factor']['required'];
        } finally {
            $set(...$saved);
        }

        config(['ivs.two_factor.required' => $policy]);

        return $policy;
    }

    public function test_by_default_admins_must_set_up_two_factor_and_staff_need_not(): void
    {
        $this->assertSame('admins', $this->policyFromEnv(null));
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertRedirect(route('profile.two-factor.start'));
        $this->get(route('profile.two-factor.start'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.')
            ->assertDontSee('recommended');

        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
        $this->get(route('profile.two-factor.start'))->assertOk()
            ->assertDontSee('Two-factor sign-in is required for your account.');

        [$adminWithTwoFactor] = $this->userWithTwoFactor(['is_admin' => true]);
        $this->actingAs($adminWithTwoFactor)->get(route('dashboard'))->assertOk();
    }

    public function test_two_factor_required_off_still_makes_it_optional(): void
    {
        $this->assertSame('off', $this->policyFromEnv('off'));
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('tfa-prompt-heading', false); // the "Not now" prompt, not enforcement
    }

    // --- Unknown values fail closed (T-087, Q-028) ---

    /** @return array<string, array{0: string, 1: string}> */
    public static function knownValues(): array
    {
        return [
            'Off' => ['Off', TwoFactorPolicy::OFF],
            'OFF with spaces' => ['  OFF ', TwoFactorPolicy::OFF],
            'Admins' => ['Admins', TwoFactorPolicy::ADMINS],
            'ADMINS with a tab' => ["\tADMINS", TwoFactorPolicy::ADMINS],
            'All' => ['All', TwoFactorPolicy::ALL],
            'all with spaces' => [' all ', TwoFactorPolicy::ALL],
        ];
    }

    #[DataProvider('knownValues')]
    public function test_known_values_work_in_any_case_and_with_spaces(string $value, string $expected): void
    {
        Log::spy();
        $this->policyFromEnv($value);

        $this->assertSame($expected, TwoFactorPolicy::current());
        Log::shouldNotHaveReceived('warning');
    }

    /** @return array<string, array{0: string}> */
    public static function unknownValues(): array
    {
        return [
            'typo' => ['admin'],
            'true' => ['true'],
            'false' => ['false'],
            'empty' => [''],
            'only spaces' => ['   '],
            'null' => ['null'],
            'yes' => ['yes'],
        ];
    }

    #[DataProvider('unknownValues')]
    public function test_an_unknown_value_requires_two_factor_for_everyone(string $value): void
    {
        Log::spy();
        $this->policyFromEnv($value);
        $staff = User::factory()->create();

        $this->assertSame(TwoFactorPolicy::ALL, TwoFactorPolicy::current());
        $this->assertTrue($staff->mustUseTwoFactor());
        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('profile.two-factor.start'));
        $this->get(route('profile.two-factor.start'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.');

        Log::shouldHaveReceived('warning')->once()
            ->withArgs(fn (string $message) => str_contains($message, 'TWO_FACTOR_REQUIRED')
                && str_contains($message, 'required for everyone'));
    }

    public function test_the_warning_names_the_value_and_is_logged_once_not_per_request(): void
    {
        Log::spy();
        config(['ivs.two_factor.required' => 'Admin']);
        $staff = User::factory()->create();

        $this->actingAs($staff);
        foreach (range(1, 3) as $request) {
            $this->get(route('dashboard'))->assertRedirect(route('profile.two-factor.start'));
        }

        Log::shouldHaveReceived('warning')->once()
            ->withArgs(fn (string $message) => str_contains($message, '"Admin"'));

        // A different bad value is a new problem, so it gets its own warning.
        config(['ivs.two_factor.required' => 'everyone']);
        TwoFactorPolicy::current();
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_unset_still_means_admins(): void
    {
        Log::spy();

        $this->assertSame(TwoFactorPolicy::ADMINS, $this->policyFromEnv(null));
        $this->assertSame(TwoFactorPolicy::ADMINS, TwoFactorPolicy::current());
        $this->assertFalse(User::factory()->create()->mustUseTwoFactor());
        $this->assertTrue(User::factory()->create(['is_admin' => true])->mustUseTwoFactor());
        Log::shouldNotHaveReceived('warning');
    }

    public function test_the_chooser_shows_the_required_notice_after_its_heading(): void
    {
        // T-075: screen readers hear the h1, then why (as on the setup page).
        config(['ivs.two_factor.required' => 'admins']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('profile.two-factor.start'))->assertOk()
            ->assertSeeInOrder(['>Set up two-factor sign-in</h1>', 'id="tfa-required-notice"', 'Choose how you'], false);

        // Not forced: no notice and no leftover wrapper.
        config(['ivs.two_factor.required' => 'off']);
        $html = $this->get(route('profile.two-factor.start'))->assertOk()->getContent();
        $this->assertStringNotContainsString('tfa-required-notice', $html);
        $this->assertMatchesRegularExpression('/Set up two-factor sign-in<\/h1>\s*(\{\{--.*?--\}\}\s*)?<p /s', $html);
    }

    public function test_the_password_confirm_page_shows_the_required_notice_after_its_heading(): void
    {
        // T-075: same order as the chooser and the setup page.
        config(['ivs.two_factor.required' => 'admins']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('password.confirm'))->assertOk()
            ->assertSeeInOrder(['>Confirm your password</h1>', 'id="tfa-required-notice"', 'For your security'], false);

        config(['ivs.two_factor.required' => 'off']);
        $html = $this->get(route('password.confirm'))->assertOk()->getContent();
        $this->assertStringNotContainsString('tfa-required-notice', $html);
        $this->assertMatchesRegularExpression('/Confirm your password<\/h1>\s*<p /', $html);
    }

    public function test_the_required_notice_survives_an_expired_password_confirmation(): void
    {
        config(['ivs.two_factor.required' => 'all']);
        $user = User::factory()->create();

        // Signed in long ago (e.g. remember-me): setup first asks for the password again.
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp])
            ->get(route('volunteers.index'))->assertRedirect(route('profile.two-factor.start'));
        $this->get(route('profile.two-factor.start'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.');
        $this->get(route('profile.two-factor.setup'))->assertRedirect(route('password.confirm'));

        $this->get(route('password.confirm'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.')
            ->assertSee("If you can't set it up now, sign out and contact an administrator.", false)
            ->assertSee('id="tfa-required-notice"', false)
            ->assertSee('Sign out');

        // Still there on the setup page itself, and gone once set up / for users not forced.
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('profile.two-factor.setup'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.');

        config(['ivs.two_factor.required' => 'off']);
        $this->get(route('password.confirm'))->assertOk()
            ->assertDontSee('Two-factor sign-in is required for your account.');
    }

    public function test_admins_policy_sends_admins_without_two_factor_to_setup(): void
    {
        config(['ivs.two_factor.required' => 'admins']);
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertRedirect(route('profile.two-factor.start'));
        $this->getJson(route('volunteers.index'))->assertForbidden()
            ->assertJson(['message' => EnsureTwoFactorEnabled::MESSAGE]);

        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
    }

    public function test_all_policy_applies_to_staff_and_lets_them_finish_setup(): void
    {
        config(['ivs.two_factor.required' => 'all']);
        $staff = User::factory()->create();

        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('profile.two-factor.start'));

        // The way through stays open: choose the app, confirm password, set up, save codes.
        $this->get(route('profile.two-factor.start'))->assertOk()
            ->assertSee('href="'.route('profile.two-factor.setup').'"', false)
            ->assertDontSee('Back to profile');
        $this->get(route('profile.two-factor.setup'))->assertRedirect(route('password.confirm'));
        $this->get(route('password.confirm'))->assertOk();
        $this->post('/password/confirm', ['password' => 'password'])->assertRedirect(route('profile.two-factor.setup'));
        $this->get(route('profile.two-factor.setup'))->assertOk();

        $staff->refresh();
        $this->post(route('profile.two-factor.confirm'), ['code' => Totp::code($staff->two_factor_secret)])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
        $this->get(route('profile.two-factor.recovery-codes'))->assertOk();

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_forced_setup_offers_no_links_that_would_bounce_back(): void
    {
        config(['ivs.two_factor.required' => 'all']);
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get(route('profile.two-factor.start'))->assertOk()->getContent();
        $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));
        foreach (['dashboard', 'volunteers.index', 'profile.edit', 'templates.edit'] as $name) {
            $this->assertStringNotContainsString('href="'.route($name).'"', $header, "No {$name} link in forced set-up.");
        }
        $this->assertStringContainsString('form="logout-form"', $header);
        $this->assertStringNotContainsString('Back to profile', $html);

        // Set-up pages point back to the chooser, and cancelling the app set-up goes there too.
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('profile.two-factor.setup'))->assertOk()
            ->assertSee('Choose another way')
            ->assertSee('href="'.route('profile.two-factor.start').'"', false)
            ->assertDontSee('Back to profile');
        $this->post(route('profile.two-factor.cancel'))->assertRedirect(route('profile.two-factor.start'));

        // Not forced: the normal links are back.
        config(['ivs.two_factor.required' => 'off']);
        $this->get(route('profile.two-factor.start'))
            ->assertSee('href="'.route('volunteers.index').'"', false)
            ->assertSee('Back to profile');
        $this->post(route('profile.two-factor.cancel'))->assertRedirect(route('profile.edit'));
    }

    public function test_signing_out_still_works_under_the_policy(): void
    {
        config(['ivs.two_factor.required' => 'all']);
        $staff = User::factory()->create();

        $this->actingAs($staff)->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    // --- Notice emails ---

    public function test_turning_on_sends_one_notice(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->confirmed()->get(route('profile.two-factor.setup'));
        $user->refresh();
        $this->post(route('profile.two-factor.confirm'), ['code' => Totp::code($user->two_factor_secret)]);

        Notification::assertSentToTimes($user, SignInSecurityChanged::class, 1);
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'enabled');
    }

    public function test_turning_off_sends_one_notice(): void
    {
        Notification::fake();
        [$user, $codes] = $this->userWithTwoFactor();

        $this->actingAs($user)->confirmed()->delete(route('profile.two-factor.destroy'), ['code' => $codes[0]]);

        Notification::assertSentToTimes($user, SignInSecurityChanged::class, 1);
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'disabled');
    }

    public function test_an_admin_reset_notifies_the_user_not_the_admin(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        [$user] = $this->userWithTwoFactor();

        $this->actingAs($admin)->confirmed()->delete(route('users.two-factor.destroy', $user));

        Notification::assertSentToTimes($user, SignInSecurityChanged::class, 1);
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'reset');
        Notification::assertNotSentTo($admin, SignInSecurityChanged::class);
    }

    public function test_signing_in_with_a_recovery_code_sends_a_notice(): void
    {
        Notification::fake();
        [$user, $codes] = $this->userWithTwoFactor();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['method' => 'recovery', 'recovery_code' => $codes[0]]);

        Notification::assertSentToTimes($user, SignInSecurityChanged::class, 1);
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'recovery_code_used');
    }

    public function test_notices_can_be_turned_off(): void
    {
        Notification::fake();
        config(['ivs.two_factor.notify' => false]);
        [$user, $codes] = $this->userWithTwoFactor();

        $this->actingAs($user)->confirmed()->delete(route('profile.two-factor.destroy'), ['code' => $codes[0]]);

        Notification::assertNothingSent();
    }

    public function test_a_broken_mailer_does_not_block_the_change(): void
    {
        config(['mail.default' => 'does-not-exist']);
        [$user, $codes] = $this->userWithTwoFactor();

        $this->actingAs($user)->confirmed()->delete(route('profile.two-factor.destroy'), ['code' => $codes[0]])
            ->assertSessionHas('status', 'Two-factor sign-in is off.');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_notice_is_short_plain_and_says_what_to_do(): void
    {
        $user = User::factory()->create(['name' => 'Sam O\'Sample']);

        $mail = (new SignInSecurityChanged('disabled'))->toMail($user);
        $text = implode("\n", $mail->introLines);

        $this->assertSame('Two-factor sign-in turned off', $mail->subject);
        $this->assertSame("Hi Sam O'Sample,", $mail->greeting);
        $this->assertStringContainsString('Two-factor sign-in was turned off for your VS Connect account on 12 Dec 2026', $text);
        $this->assertStringContainsString("If this wasn't you, contact an administrator straight away.", $text);
        $this->assertSame([], $mail->actionText ? [$mail->actionText] : []); // no buttons or links to click
    }

    public function test_the_reset_notice_does_not_say_if_this_wasnt_you(): void
    {
        $text = implode("\n", (new SignInSecurityChanged('reset'))->toMail(User::factory()->create())->introLines);

        $this->assertStringContainsString('An administrator reset two-factor sign-in for your VS Connect account on', $text);
        $this->assertStringContainsString('You can now sign in with just your password.', $text);
        $this->assertStringContainsString("If you weren't expecting this, contact an administrator.", $text);
        $this->assertStringNotContainsString("If this wasn't you", $text);
    }

    public function test_the_recovery_code_notice_says_sign_in_to(): void
    {
        $text = implode("\n", (new SignInSecurityChanged('recovery_code_used'))->toMail(User::factory()->create())->introLines);

        $this->assertStringContainsString('A recovery code was used to sign in to your VS Connect account on', $text);
    }

    public function test_the_text_and_html_parts_use_only_the_product_name_with_no_markdown_or_footer(): void
    {
        Setting::set('tool_name', 'Hall Helpers'); // a leftover row from before T-062 is ignored
        config(['app.name' => 'Some Other Name']);
        $user = User::factory()->create(['name' => 'Sam O\'Sample']);
        $mail = (new SignInSecurityChanged('enabled'))->toMail($user);

        $text = view($mail->view['text'], $mail->viewData)->render();
        $html = view($mail->view['html'], $mail->viewData)->render();

        $this->assertStringStartsWith("Hi Sam O'Sample,", ltrim($text));
        $this->assertStringContainsString('for your VS Connect account on', $text);
        $this->assertStringContainsString('— VS Connect', $text);
        $this->assertStringNotContainsString('#', $text);
        $this->assertStringNotContainsString('&#039;', $text);
        foreach ([$text, $html] as $part) {
            $this->assertStringNotContainsString('Some Other Name', $part);
            $this->assertStringNotContainsString('Hall Helpers', $part);
            $this->assertStringNotContainsString('©', $part);
            $this->assertStringNotContainsString('All rights reserved', $part);
        }
        $this->assertStringContainsString('VS Connect', $html);
    }

    public function test_every_event_has_a_subject(): void
    {
        $this->assertSame(
            ['enabled', 'disabled', 'reset', 'recovery_code_used', 'key_added', 'key_removed', 'app_added', 'app_removed'],
            array_keys(SignInSecurityChanged::EVENTS),
        );
    }
}
