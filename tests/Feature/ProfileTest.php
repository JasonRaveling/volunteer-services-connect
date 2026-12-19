<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_user_can_view_their_profile(): void
    {
        $user = User::factory()->create(['name' => 'Me Myself']);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Me Myself')
            ->assertSee($user->email);
    }

    public function test_user_can_update_name_and_email(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Renamed',
            'email' => 'renamed@example.com',
            'current_password' => 'password',
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertSame('renamed@example.com', $user->email);
    }

    public function test_changing_password_requires_the_correct_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('current-pass')]);

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'wrong-pass',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('current-pass', $user->refresh()->password));
    }

    public function test_user_can_change_password_with_the_correct_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('current-pass')]);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'current-pass',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_user_can_keep_their_own_email(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.com']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Same Email',
            'email' => 'mine@example.com',
        ])->assertRedirect(route('profile.edit'));

        $this->assertSame('Same Email', $user->refresh()->name);
    }

    public function test_two_factor_method_buttons_are_primary_whether_two_factor_is_off_or_on(): void
    {
        // T-064: "Set up authenticator app" and "Add a security key" are both indigo (primary).
        $off = User::factory()->create();
        $keyOnly = User::factory()->create(); // two-factor on through a key, no app yet
        $keyOnly->passkeys()->create(['name' => 'Desk key', 'credential_id' => Str::random(32), 'credential' => ['note' => 'placeholder']]);
        $this->assertTrue($keyOnly->fresh()->hasTwoFactorEnabled());

        foreach (['off' => $off, 'on, key only' => $keyOnly->fresh()] as $state => $user) {
            $html = preg_replace('/\s+/', ' ', $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent());
            foreach ([route('profile.two-factor.setup') => 'Set up authenticator app', route('profile.two-factor.keys.create') => 'Add a security key'] as $href => $text) {
                $this->assertMatchesRegularExpression(
                    '#<a href="'.preg_quote($href, '#').'" class="[^"]*bg-indigo-600 text-white[^"]*">\s*'.$text.'\s*</a>#',
                    $html,
                    "{$text} ({$state})",
                );
            }
        }
    }
}
