<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VolunteerEditLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_edit_form_acquires_a_lock(): void
    {
        $user = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($user)->get(route('volunteers.edit', $volunteer))->assertOk();

        $this->assertDatabaseHas('edit_locks', [
            'lockable_type' => $volunteer->getMorphClass(),
            'lockable_id' => $volunteer->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_a_second_user_gets_a_read_only_form(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($owner)->get(route('volunteers.edit', $volunteer))->assertOk();

        $this->actingAs($other)->get(route('volunteers.edit', $volunteer))
            ->assertOk()
            ->assertSee('has been editing this since')
            ->assertSee($owner->name)
            ->assertSee('Back to list'); // read-only: no Save button
    }

    public function test_saving_releases_the_lock(): void
    {
        $user = User::factory()->create();
        $department = Department::factory()->create();
        $volunteer = Volunteer::factory()->create();
        $volunteer->departments()->attach($department);

        $this->actingAs($user)->get(route('volunteers.edit', $volunteer))->assertOk();
        $this->assertDatabaseCount('edit_locks', 1);

        $this->actingAs($user)->put(route('volunteers.update', $volunteer), [
            'first_name' => $volunteer->first_name,
            'last_name' => $volunteer->last_name,
            'departments' => [$department->id],
            'status' => 'approved',
            'version' => $volunteer->version,
        ])->assertRedirect(route('volunteers.index'));

        $this->assertDatabaseCount('edit_locks', 0);
    }

    public function test_a_stale_version_is_rejected(): void
    {
        $user = User::factory()->create();
        $department = Department::factory()->create();
        $volunteer = Volunteer::factory()->create(['version' => 3, 'first_name' => 'Original']);
        $volunteer->departments()->attach($department);

        $this->actingAs($user)
            ->from(route('volunteers.edit', $volunteer))
            ->put(route('volunteers.update', $volunteer), [
                'first_name' => 'Changed',
                'last_name' => $volunteer->last_name,
                'departments' => [$department->id],
                'status' => 'approved',
                'version' => 1, // stale: the row is at version 3
            ])
            ->assertRedirect(route('volunteers.edit', $volunteer))
            ->assertSessionHas('version_conflict');

        $this->assertSame('Original', $volunteer->fresh()->first_name);
    }

    public function test_heartbeat_renews_and_release_clears_the_lock(): void
    {
        $user = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($user)->get(route('volunteers.edit', $volunteer));

        $this->actingAs($user)->postJson(route('volunteers.lock.heartbeat', $volunteer))
            ->assertOk()->assertJson(['ok' => true]);

        $this->actingAs($user)->deleteJson(route('volunteers.lock.destroy', $volunteer))->assertOk();
        $this->assertDatabaseCount('edit_locks', 0);
    }

    public function test_an_admin_can_force_unlock(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($owner)->get(route('volunteers.edit', $volunteer));
        $this->assertDatabaseCount('edit_locks', 1);

        $this->actingAs($admin)->deleteJson(route('volunteers.lock.destroy', [$volunteer, 'force' => 1]))->assertOk();
        $this->assertDatabaseCount('edit_locks', 0);
    }
}
