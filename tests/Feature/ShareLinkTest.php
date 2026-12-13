<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ShareLinkTest extends TestCase
{
    use RefreshDatabase;

    // --- management (authenticated) ---

    public function test_guests_cannot_manage_share_links(): void
    {
        $department = Department::factory()->create();

        $this->post(route('departments.share.store', $department))->assertRedirect(route('login'));
    }

    public function test_a_manager_can_generate_and_rotate_a_token(): void
    {
        $department = Department::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();
        $first = $department->refresh()->share_token;
        $this->assertNotNull($first);
        $this->assertNotNull($department->share_token_created_at);

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();
        $this->assertNotSame($first, $department->refresh()->share_token);
    }

    public function test_a_manager_can_set_and_remove_a_passphrase(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok']);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => 'letmein'])->assertRedirect();
        $this->assertTrue(Hash::check('letmein', $department->refresh()->share_passphrase_hash));

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => ''])->assertRedirect();
        $this->assertNull($department->refresh()->share_passphrase_hash);
    }

    public function test_a_manager_can_revoke_the_link(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok', 'share_passphrase_hash' => Hash::make('x')]);
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('departments.share.destroy', $department))->assertRedirect();

        $department->refresh();
        $this->assertNull($department->share_token);
        $this->assertNull($department->share_passphrase_hash);
    }

    public function test_the_edit_page_renders_the_share_section(): void
    {
        $user = User::factory()->create();

        $without = Department::factory()->create();
        $this->actingAs($user)->get(route('departments.edit', $without))
            ->assertOk()
            ->assertSee('Shareable overseer link')
            ->assertSee('Generate share link');

        $with = Department::factory()->create(['share_token' => 'existing-token', 'share_token_created_at' => now()]);
        $this->actingAs($user)->get(route('departments.edit', $with))
            ->assertOk()
            ->assertSee('existing-token')
            ->assertSee('Rotate link');
    }

    // --- public page ---

    public function test_unknown_token_is_404(): void
    {
        $this->get(route('share.show', 'nope'))->assertNotFound();
    }

    public function test_public_page_shows_the_list_hides_internal_notes_and_is_noindex(): void
    {
        $department = Department::factory()->create(['share_token' => 'sharetoken123']);
        $volunteer = Volunteer::factory()->create([
            'first_name' => 'Pat', 'last_name' => 'Public', 'status' => 'waiting',
            'notes_public' => 'arrives Friday', 'notes_internal' => 'SECRET internal note',
        ]);
        $volunteer->departments()->attach($department);

        $response = $this->get(route('share.show', 'sharetoken123'));

        $response->assertOk()
            ->assertSee('Pat Public')
            ->assertSee('arrives Friday')          // public note shown
            ->assertDontSee('SECRET internal note'); // internal note never exposed

        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    public function test_passphrase_protected_page_requires_the_passphrase(): void
    {
        $department = Department::factory()->create(['share_token' => 'prot', 'share_passphrase_hash' => Hash::make('open-sesame')]);
        $volunteer = Volunteer::factory()->create(['first_name' => 'Hidden', 'last_name' => 'Person']);
        $volunteer->departments()->attach($department);

        // Locked: the unlock form, not the list.
        $this->get(route('share.show', 'prot'))
            ->assertOk()
            ->assertSee('Enter passphrase')
            ->assertDontSee('Hidden Person');

        // Wrong passphrase is rejected.
        $this->post(route('share.unlock', 'prot'), ['passphrase' => 'wrong'])
            ->assertSessionHasErrors('passphrase');

        // Correct passphrase unlocks for the session.
        $this->post(route('share.unlock', 'prot'), ['passphrase' => 'open-sesame'])
            ->assertRedirect(route('share.show', 'prot'));

        $this->get(route('share.show', 'prot'))
            ->assertOk()
            ->assertSee('Hidden Person');
    }
}
