<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_guests_are_redirected(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_non_admins_cannot_access_user_management(): void
    {
        $nonAdmin = User::factory()->create(['is_admin' => false]);
        $target = User::factory()->create();

        $this->actingAs($nonAdmin)->get(route('users.index'))->assertForbidden();
        $this->actingAs($nonAdmin)->get(route('users.create'))->assertForbidden();
        $this->actingAs($nonAdmin)->post(route('users.store'))->assertForbidden();
        $this->actingAs($nonAdmin)->get(route('users.edit', $target))->assertForbidden();
        $this->actingAs($nonAdmin)->put(route('users.update', $target))->assertForbidden();
        $this->actingAs($nonAdmin)->delete(route('users.destroy', $target))->assertForbidden();
    }

    public function test_admin_can_see_the_user_list(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => 'Jane Tester']);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Jane Tester')
            ->assertSee($admin->name);
    }

    public function test_admin_can_create_a_user(): void
    {
        $this->actingAs($this->admin())->post(route('users.store'), [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'is_admin' => '1',
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'new@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_creating_requires_a_confirmed_password(): void
    {
        $this->actingAs($this->admin())->from(route('users.create'))->post(route('users.store'), [
            'name' => 'No Pass',
            'email' => 'nopass@example.com',
            'password' => '',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'nopass@example.com']);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($this->admin())->from(route('users.create'))->post(route('users.store'), [
            'name' => 'Dup',
            'email' => 'taken@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertSessionHasErrors('email');
    }

    public function test_admin_can_update_a_user_without_changing_the_password(): void
    {
        $user = User::factory()->create(['name' => 'Old Name', 'password' => Hash::make('original')]);

        $this->actingAs($this->admin())->put(route('users.update', $user), [
            'name' => 'New Name',
            'email' => $user->email,
            'password' => '',
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertTrue(Hash::check('original', $user->password));
    }

    public function test_admin_can_change_a_users_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin())->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check('brand-new-pass', $user->refresh()->password));
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_cannot_reach_zero_administrators(): void
    {
        $admin = $this->admin();
        $second = User::factory()->create(['is_admin' => true]);

        // Two admins exist — removing one is allowed.
        $this->actingAs($admin)->delete(route('users.destroy', $second))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $second->id]);

        // Only one admin left: they can't delete themselves.
        $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertSessionHas('error');
    }

    public function test_cannot_demote_the_last_administrator(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_admin' => '0',
        ])->assertSessionHas('error');

        $this->assertTrue($admin->refresh()->is_admin);
    }

    public function test_admin_can_delete_another_user(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($this->admin())->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
