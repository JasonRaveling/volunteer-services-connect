<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CongregationManagementTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create();
    }

    public function test_index_and_forms_render(): void
    {
        $congregation = Congregation::factory()->create();
        $manager = $this->manager();

        $this->actingAs($manager)->get(route('congregations.index'))->assertOk()->assertSee($congregation->name);
        $this->actingAs($manager)->get(route('congregations.create'))->assertOk()->assertSee('Add congregation');
        $this->actingAs($manager)->get(route('congregations.edit', $congregation))->assertOk()->assertSee('Edit congregation');
    }

    public function test_can_create_a_congregation(): void
    {
        $this->actingAs($this->manager())
            ->post(route('congregations.store'), ['name' => 'Ely', 'email' => 'ely@example.com'])
            ->assertRedirect(route('congregations.index'));

        $this->assertDatabaseHas('congregations', ['name' => 'Ely', 'email' => 'ely@example.com']);
    }

    public function test_name_is_required(): void
    {
        $this->actingAs($this->manager())
            ->from(route('congregations.create'))
            ->post(route('congregations.store'), ['name' => ''])
            ->assertRedirect(route('congregations.create'))
            ->assertSessionHasErrors('name');
    }

    public function test_deleting_a_congregation_unsets_it_on_volunteers(): void
    {
        $congregation = Congregation::factory()->create();
        $volunteer = Volunteer::factory()->for($congregation)->create();

        $this->actingAs($this->manager())
            ->delete(route('congregations.destroy', $congregation))
            ->assertRedirect(route('congregations.index'));

        $this->assertModelMissing($congregation);
        $this->assertNull($volunteer->fresh()->congregation_id);
    }

    public function test_name_must_be_unique_case_insensitive(): void
    {
        Congregation::factory()->create(['name' => 'Ely']);

        $this->actingAs($this->manager())
            ->from(route('congregations.create'))
            ->post(route('congregations.store'), ['name' => 'ELY'])
            ->assertRedirect(route('congregations.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Congregation::count());
    }

    public function test_a_congregation_can_keep_its_own_name_on_update(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Ely']);

        $this->actingAs($this->manager())
            ->put(route('congregations.update', $congregation), ['name' => 'Ely', 'email' => 'x@example.com'])
            ->assertRedirect(route('congregations.index'))
            ->assertSessionHasNoErrors();
    }

    public function test_editing_acquires_a_lock_and_rejects_a_stale_version(): void
    {
        $user = User::factory()->create();
        $congregation = Congregation::factory()->create(['name' => 'Ely', 'version' => 2]);

        $this->actingAs($user)->get(route('congregations.edit', $congregation))->assertOk();
        $this->assertDatabaseHas('edit_locks', [
            'lockable_type' => $congregation->getMorphClass(),
            'lockable_id' => $congregation->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('congregations.edit', $congregation))
            ->put(route('congregations.update', $congregation), ['name' => 'Renamed', 'version' => 1])
            ->assertSessionHas('version_conflict');

        $this->assertSame('Ely', $congregation->fresh()->name);
    }

    public function test_a_second_user_gets_a_read_only_congregation_form(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $congregation = Congregation::factory()->create();

        $this->actingAs($owner)->get(route('congregations.edit', $congregation));

        $this->actingAs($other)->get(route('congregations.edit', $congregation))
            ->assertOk()
            ->assertSee('has been editing this since')
            ->assertSee('Back to list');
    }
}
