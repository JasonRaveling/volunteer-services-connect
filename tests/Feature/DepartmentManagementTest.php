<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create();
    }

    public function test_index_and_forms_render(): void
    {
        $department = Department::factory()->create();
        $department->overseers()->create(['name' => 'Bro A']);
        $manager = $this->manager();

        $this->actingAs($manager)->get(route('departments.index'))->assertOk()->assertSee($department->name);
        $this->actingAs($manager)->get(route('departments.create'))->assertOk()->assertSee('Add department');
        $this->actingAs($manager)->get(route('departments.edit', $department))->assertOk()->assertSee('Bro A');
    }

    public function test_can_create_a_department_with_overseers(): void
    {
        $this->actingAs($this->manager())
            ->post(route('departments.store'), [
                'name' => 'Attendants',
                'overseers' => [
                    ['name' => 'Bro A', 'email' => 'a@example.com'],
                    ['name' => 'Bro B', 'email' => ''],
                ],
            ])
            ->assertRedirect(route('departments.index'));

        $department = Department::firstWhere('name', 'Attendants');
        $this->assertEqualsCanonicalizing(['Bro A', 'Bro B'], $department->overseers->pluck('name')->all());
    }

    public function test_at_least_one_overseer_is_required(): void
    {
        $this->actingAs($this->manager())
            ->from(route('departments.create'))
            ->post(route('departments.store'), [
                'name' => 'No Overseers',
                'overseers' => [['name' => '', 'email' => '']], // blank row is stripped -> none
            ])
            ->assertRedirect(route('departments.create'))
            ->assertSessionHasErrors('overseers');

        $this->assertDatabaseCount('departments', 0);
    }

    public function test_update_replaces_overseers(): void
    {
        $department = Department::factory()->create();
        $department->overseers()->create(['name' => 'Old Guy']);

        $this->actingAs($this->manager())
            ->put(route('departments.update', $department), [
                'name' => $department->name,
                'overseers' => [['name' => 'New Guy', 'email' => 'new@example.com']],
            ])
            ->assertRedirect(route('departments.index'));

        $this->assertEqualsCanonicalizing(['New Guy'], $department->fresh()->overseers->pluck('name')->all());
    }

    public function test_cannot_delete_a_department_with_volunteers(): void
    {
        $department = Department::factory()->create();
        $volunteer = Volunteer::factory()->create();
        $volunteer->departments()->attach($department);

        $this->actingAs($this->manager())
            ->delete(route('departments.destroy', $department))
            ->assertSessionHas('error');

        $this->assertModelExists($department);
    }

    public function test_can_delete_an_empty_department(): void
    {
        $department = Department::factory()->create();
        $department->overseers()->create(['name' => 'Solo']);

        $this->actingAs($this->manager())
            ->delete(route('departments.destroy', $department))
            ->assertRedirect(route('departments.index'));

        $this->assertModelMissing($department);
    }

    public function test_name_must_be_unique_case_insensitive(): void
    {
        Department::factory()->create(['name' => 'Attendants']);

        $this->actingAs($this->manager())
            ->from(route('departments.create'))
            ->post(route('departments.store'), [
                'name' => 'attendants',
                'overseers' => [['name' => 'Bro A', 'email' => '']],
            ])
            ->assertRedirect(route('departments.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Department::count());
    }

    public function test_editing_acquires_a_lock_and_rejects_a_stale_version(): void
    {
        $user = User::factory()->create();
        $department = Department::factory()->create(['name' => 'Attendants', 'version' => 2]);
        $department->overseers()->create(['name' => 'Bro A']);

        $this->actingAs($user)->get(route('departments.edit', $department))->assertOk();
        $this->assertDatabaseHas('edit_locks', [
            'lockable_type' => $department->getMorphClass(),
            'lockable_id' => $department->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('departments.edit', $department))
            ->put(route('departments.update', $department), [
                'name' => 'Renamed',
                'overseers' => [['name' => 'Bro A', 'email' => '']],
                'version' => 1,
            ])
            ->assertSessionHas('version_conflict');

        $this->assertSame('Attendants', $department->fresh()->name);
    }

    public function test_a_second_user_gets_a_read_only_department_form(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $department = Department::factory()->create();
        $department->overseers()->create(['name' => 'Bro A']);

        $this->actingAs($owner)->get(route('departments.edit', $department));

        $this->actingAs($other)->get(route('departments.edit', $department))
            ->assertOk()
            ->assertSee('has been editing this since')
            ->assertSee('Back to list');
    }
}
