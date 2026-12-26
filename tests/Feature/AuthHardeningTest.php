<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** T-111: current-password rate limit, equal login work, forgot-password after the response + limits. */
class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    // --- Current password rate limit (L-1) ---

    public function test_the_sixth_password_confirm_in_a_minute_is_refused_even_if_correct(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->from(route('password.confirm'))
                ->post(route('password.confirm'), ['password' => 'wrong-'.$i])
                ->assertSessionHasErrors(['password' => ConfirmPasswordController::WRONG_PASSWORD]);
        }

        $this->actingAs($user)->from(route('password.confirm'))
            ->post(route('password.confirm'), ['password' => 'password'])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHasErrors('password')
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->assertMatchesRegularExpression('/^Too many attempts\. Wait \d+ seconds, then try again\.$/', session('errors')->first('password'));

        // A minute later the correct password works again.
        $this->travel(61)->seconds();
        $this->actingAs($user)->post(route('password.confirm'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_the_password_confirm_errors_are_shown_linked_to_the_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('password.confirm'))
            ->post(route('password.confirm'), ['password' => 'wrong']);
        $html = $this->actingAs($user)->get(route('password.confirm'))->getContent();
        $this->assertStringContainsString(e(ConfirmPasswordController::WRONG_PASSWORD), $html);
        $this->assertMatchesRegularExpression('/aria-describedby="password-error/', $html);
        $this->assertMatchesRegularExpression('/aria-invalid="true"/', $html);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('password.confirm'), ['password' => 'wrong']);
        }
        $this->actingAs($user)->from(route('password.confirm'))
            ->post(route('password.confirm'), ['password' => 'wrong']);
        $html = $this->actingAs($user)->get(route('password.confirm'))->getContent();
        $this->assertMatchesRegularExpression('/id="password-error"[^>]*>\s*Too many attempts\. Wait \d+ seconds/', $html);
    }

    public function test_the_sixth_current_password_check_on_the_profile_is_refused_even_if_correct(): void
    {
        $user = User::factory()->create(['password' => 'current-pass']);
        $change = fn (string $current) => $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => $current,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $change('wrong-'.$i)->assertSessionHasErrors(['current_password' => 'The password is incorrect.']);
        }

        $change('current-pass')->assertSessionHasErrors('current_password');
        $this->assertMatchesRegularExpression('/^Too many attempts\. Wait \d+ seconds/', session('errors')->first('current_password'));
        $this->assertTrue(Hash::check('current-pass', $user->refresh()->password));
    }

    public function test_the_confirm_page_and_the_profile_share_one_limit_per_user_and_ip(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('password.confirm'), ['password' => 'wrong']);
        }

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => 'new@example.com', 'current_password' => 'password',
        ])->assertSessionHasErrors('current_password');
        $this->assertNotSame('new@example.com', $user->refresh()->email);

        // Another user, or the same user from another IP, has their own count.
        $this->actingAs($other)->post(route('password.confirm'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
            ->post(route('password.confirm'), ['password' => 'password'])->assertSessionHasNoErrors();
    }

    public function test_one_user_gets_ten_wrong_current_passwords_an_hour_from_any_ip(): void
    {
        // T-118: a stolen session used from many addresses can't keep guessing.
        $user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => "10.1.0.$i"])
                ->post(route('password.confirm'), ['password' => 'wrong'])
                ->assertSessionHasErrors(['password' => ConfirmPasswordController::WRONG_PASSWORD]);
        }

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
            ->post(route('password.confirm'), ['password' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertMatchesRegularExpression('/^Too many attempts\. Wait \d+ minutes, then try again\.$/', session('errors')->first('password'));

        $this->travel(61)->minutes();
        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
            ->post(route('password.confirm'), ['password' => 'password'])
            ->assertSessionHasNoErrors();
    }

    // --- Equal login work (L-2) ---

    /** @return array<string, array{0: string}> */
    public static function accountKinds(): array
    {
        return ['unknown email' => ['unknown'], 'no two-factor' => ['plain'], 'two-factor' => ['two-factor']];
    }

    #[DataProvider('accountKinds')]
    public function test_a_wrong_password_runs_exactly_one_hash_check_for_every_kind_of_account(string $kind): void
    {
        $user = User::factory()->create(['email' => 'known@example.com']);
        if ($kind === 'two-factor') {
            $tfa = app(TwoFactor::class);
            $tfa->pendingSecret($user);
            $tfa->confirm($user, $tfa->currentStep());
            $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        }
        $email = $kind === 'unknown' ? 'nobody@example.com' : 'known@example.com';
        $this->post(route('login'), ['email' => 'warm@example.com', 'password' => 'x']); // creates the dummy hash

        $hasher = $this->countingHasher();
        $started = microtime(true);
        $this->from(route('login'))->post(route('login'), ['email' => $email, 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertSame(['check' => 1], $hasher->calls);
        $this->assertGreaterThanOrEqual(0.2, microtime(true) - $started, 'A wrong password waits out the timebox.');
        $this->assertGuest();
    }

    /** Wraps the real hasher behind the Hash facade and counts make/check calls. */
    private function countingHasher(): object
    {
        $hasher = new class(Hash::getFacadeRoot()) implements Hasher
        {
            /** @var array<string, int> */
            public array $calls = [];

            public function __construct(private Hasher $inner) {}

            public function info($hashedValue)
            {
                return $this->inner->info($hashedValue);
            }

            public function make($value, array $options = [])
            {
                $this->calls['make'] = ($this->calls['make'] ?? 0) + 1;

                return $this->inner->make($value, $options);
            }

            public function check($value, $hashedValue, array $options = [])
            {
                $this->calls['check'] = ($this->calls['check'] ?? 0) + 1;

                return $this->inner->check($value, $hashedValue, $options);
            }

            public function needsRehash($hashedValue, array $options = [])
            {
                return $this->inner->needsRehash($hashedValue, $options);
            }
        };
        Hash::swap($hasher);

        return $hasher;
    }

    public function test_the_right_password_still_signs_in_with_and_without_two_factor(): void
    {
        $plain = User::factory()->create();
        $this->post(route('login'), ['email' => $plain->email, 'password' => 'password'])->assertRedirect('/home');
        $this->assertAuthenticatedAs($plain);
        auth()->logout();

        $twoFactor = User::factory()->create();
        $tfa = app(TwoFactor::class);
        $tfa->pendingSecret($twoFactor);
        $tfa->confirm($twoFactor, $tfa->currentStep());
        $this->post(route('login'), ['email' => $twoFactor->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }

    // --- Forgot password after the response + limits (L-5) ---

    public function test_the_reset_token_and_email_are_made_only_after_the_response(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        $request = Request::create(route('password.email'), 'POST', ['email' => 'known@example.com']);
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);
        $response = $this->app->make(ForgotPasswordController::class)->sendResetLinkEmail($request);

        $this->assertSame(ForgotPasswordController::GENERIC_STATUS, $response->getSession()->get('status'));
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $this->app->terminate();

        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertSame(1, DB::table('password_reset_tokens')->count());
    }

    public function test_a_mail_failure_after_the_response_is_reported_not_thrown(): void
    {
        User::factory()->create(['email' => 'known@example.com']);
        Exceptions::fake();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP down'));

        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'known@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'SMTP down');
    }

    public function test_one_ip_gets_five_reset_requests_a_minute(): void
    {
        Notification::fake();
        $users = User::factory()->count(6)->sequence(fn ($s) => ['email' => "user{$s->index}@example.com"])->create();

        foreach ($users as $user) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);
        }

        Notification::assertSentTimes(ResetPassword::class, 5);
        Notification::assertNotSentTo($users->last(), ResetPassword::class);

        $this->travel(61)->seconds();
        $this->post(route('password.email'), ['email' => $users->last()->email]);
        Notification::assertSentTo($users->last(), ResetPassword::class);
    }

    public function test_one_email_gets_three_reset_requests_an_hour_from_any_ip(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        for ($i = 1; $i <= 4; $i++) {
            // Past the broker's own 60-second throttle, from a new IP each time, mixed case.
            $this->travel(2)->minutes();
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->from(route('password.request'))
                ->post(route('password.email'), ['email' => $i % 2 ? 'Known@Example.com' : 'known@example.com'])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);
        }

        Notification::assertSentTimes(ResetPassword::class, 3);

        $this->travel(1)->hours();
        $this->post(route('password.email'), ['email' => 'known@example.com']);
        Notification::assertSentTimes(ResetPassword::class, 4);
    }

    public function test_over_the_limit_known_and_unknown_emails_look_the_same(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'known@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => "filler$i@example.com"]);
        }

        $known = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'known@example.com']);
        $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com']);

        foreach ([$known, $unknown] as $response) {
            $response->assertRedirect(route('password.request'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);
        }
        Notification::assertNothingSent();
    }

    public function test_a_request_refused_by_the_ip_limit_does_not_use_up_the_email_quota(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => "filler$i@example.com"]);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'known@example.com']); // refused by the IP limit
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post(route('password.email'), ['email' => 'known@example.com']);
        Notification::assertSentTo($user, ResetPassword::class);
    }
}
