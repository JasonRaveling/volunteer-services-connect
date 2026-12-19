<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** T-007: email change needs the password, password changes end other sessions, no reset enumeration. */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    // --- Email change (F-04) ---

    public function test_changing_email_without_the_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new@example.com',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasErrors('current_password');

        $this->assertSame('old@example.com', $user->refresh()->email);
    }

    public function test_changing_email_with_a_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new@example.com',
            'current_password' => 'not-my-password',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame('old@example.com', $user->refresh()->email);
    }

    public function test_changing_email_with_the_correct_current_password_is_saved(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new@example.com',
            'current_password' => 'password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

        $this->assertSame('new@example.com', $user->refresh()->email);
    }

    public function test_a_name_only_change_needs_no_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'New Name',
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Name', $user->refresh()->name);
    }

    public function test_the_profile_form_links_the_current_password_hint_and_error(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new@example.com',
        ]);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('id="current_password-help"', false)
            // Error first, then the hint (T-033 Part 3 #3).
            ->assertSee('aria-describedby="current_password-error current_password-help"', false)
            ->assertSee('id="current_password-error"', false)
            ->assertSee('Enter your current password to change your email or password.');
    }

    // --- Sessions after a password change (F-05) ---

    public function test_a_stale_session_is_signed_out_after_the_password_changes_elsewhere(): void
    {
        $user = User::factory()->create();

        // First request stores the password hash in this session (auth.session middleware).
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        // The password changes somewhere else (another device, or an admin).
        $user->forceFill(['password' => Hash::make('changed-elsewhere')])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_changing_your_password_keeps_you_signed_in_here(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('profile.edit'));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_changing_your_password_ends_your_other_sessions_and_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $oldToken = $user->remember_token;
        $this->insertSession('my-other-device', $user);
        $this->insertSession('someone-else', $other);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseMissing('sessions', ['id' => 'my-other-device']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
        $this->assertNotSame($oldToken, $user->refresh()->remember_token);
    }

    public function test_a_profile_save_without_a_new_password_keeps_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $oldToken = $user->remember_token;
        $this->insertSession('my-other-device', $user);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Renamed',
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sessions', ['id' => 'my-other-device']);
        $this->assertSame($oldToken, $user->refresh()->remember_token);
    }

    public function test_an_admin_password_reset_ends_the_users_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create(['is_admin' => true]);
        $target = User::factory()->create();
        $oldToken = $target->remember_token;
        $this->insertSession('target-desk-pc', $target);

        $this->actingAs($admin)->put(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'password' => 'reset-by-admin',
            'password_confirmation' => 'reset-by-admin',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'target-desk-pc']);
        $this->assertNotSame($oldToken, $target->refresh()->remember_token);
    }

    // --- Reset-link enumeration (F-06) ---

    public function test_reset_requests_give_the_same_response_for_known_and_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        $known = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'known@example.com']);
        $unknown = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com']);

        foreach ([$known, $unknown] as $response) {
            $response->assertRedirect(route('password.request'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);
        }

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_a_throttled_reset_request_looks_the_same_too(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'known@example.com']);

        $this->post(route('password.email'), ['email' => 'known@example.com']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'known@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', ForgotPasswordController::GENERIC_STATUS);

        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
