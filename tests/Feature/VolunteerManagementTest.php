<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VolunteerManagementTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create();
    }

    public function test_guests_are_redirected_from_volunteer_index(): void
    {
        $this->get(route('volunteers.index'))->assertRedirect(route('login'));
    }

    public function test_index_lists_volunteers(): void
    {
        Volunteer::factory()->create(['first_name' => 'Zelda', 'last_name' => 'Quux']);

        $this->actingAs($this->manager())
            ->get(route('volunteers.index'))
            ->assertOk()
            ->assertSee('Zelda Quux');
    }

    public function test_can_create_a_volunteer(): void
    {
        $congregation = Congregation::factory()->create();
        $deptA = Department::factory()->create();
        $deptB = Department::factory()->create();

        $this->actingAs($this->manager())
            ->post(route('volunteers.store'), [
                'first_name' => 'John',
                'last_name' => 'Smith',
                'congregation_id' => $congregation->id,
                'departments' => [$deptA->id, $deptB->id],
                'status' => 'approved',
                'notes_public' => 'Public note',
                'notes_internal' => 'Internal note',
            ])
            ->assertRedirect(route('volunteers.index'));

        $volunteer = Volunteer::firstWhere('first_name', 'John');
        $this->assertSame($congregation->id, $volunteer->congregation_id);
        $this->assertSame('approved', $volunteer->status);
        $this->assertNotNull($volunteer->status_updated_at);
        $this->assertEqualsCanonicalizing([$deptA->id, $deptB->id], $volunteer->departments->pluck('id')->all());
    }

    public function test_a_volunteer_requires_at_least_one_department(): void
    {
        $this->actingAs($this->manager())
            ->from(route('volunteers.create'))
            ->post(route('volunteers.store'), [
                'first_name' => 'No',
                'last_name' => 'Dept',
                'status' => 'waiting',
            ])
            ->assertRedirect(route('volunteers.create'))
            ->assertSessionHasErrors('departments');

        $this->assertDatabaseCount('volunteers', 0);
    }

    public function test_can_update_a_volunteer(): void
    {
        $volunteer = Volunteer::factory()->create(['status' => 'waiting']);
        $department = Department::factory()->create();

        $this->actingAs($this->manager())
            ->put(route('volunteers.update', $volunteer), [
                'first_name' => $volunteer->first_name,
                'last_name' => $volunteer->last_name,
                'departments' => [$department->id],
                'status' => 'denied',
            ])
            ->assertRedirect(route('volunteers.index'));

        $volunteer->refresh();
        $this->assertSame('denied', $volunteer->status);
        $this->assertSame([$department->id], $volunteer->departments->pluck('id')->all());
    }

    public function test_can_delete_a_volunteer(): void
    {
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($this->manager())
            ->delete(route('volunteers.destroy', $volunteer))
            ->assertRedirect(route('volunteers.index'));

        $this->assertModelMissing($volunteer);
    }

    public function test_congregation_quick_add_returns_json(): void
    {
        $this->actingAs($this->manager())
            ->postJson(route('congregations.store'), ['name' => 'New Cong', 'email' => 'boe@example.com'])
            ->assertCreated()
            ->assertJsonFragment(['name' => 'New Cong']);

        $this->assertDatabaseHas('congregations', ['name' => 'New Cong', 'email' => 'boe@example.com']);
    }

    public function test_create_and_edit_forms_render(): void
    {
        $manager = $this->manager();
        Congregation::factory()->create();
        Department::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->actingAs($manager)->get(route('volunteers.create'))->assertOk()->assertSee('Add volunteer');
        $this->actingAs($manager)->get(route('volunteers.edit', $volunteer))->assertOk()->assertSee('Edit volunteer');
    }

    public function test_duplicate_name_in_same_congregation_warns_and_does_not_save(): void
    {
        $congregation = Congregation::factory()->create();
        $department = Department::factory()->create();
        Volunteer::factory()->for($congregation)->create(['first_name' => 'John', 'last_name' => 'Smith']);
        $manager = $this->manager();

        $this->actingAs($manager)
            ->from(route('volunteers.create'))
            ->post(route('volunteers.store'), [
                'first_name' => 'John', 'last_name' => 'Smith',
                'congregation_id' => $congregation->id, 'departments' => [$department->id], 'status' => 'waiting',
            ])
            ->assertRedirect(route('volunteers.create'))
            ->assertSessionHas('duplicate_volunteer_id');

        $this->assertSame(1, Volunteer::count());

        // The warning banner (with the override button) renders back on the form.
        $this->actingAs($manager)->get(route('volunteers.create'))->assertSee('Save anyway');
    }

    public function test_duplicate_can_be_saved_with_override(): void
    {
        $congregation = Congregation::factory()->create();
        $department = Department::factory()->create();
        Volunteer::factory()->for($congregation)->create(['first_name' => 'John', 'last_name' => 'Smith']);

        $this->actingAs($this->manager())
            ->post(route('volunteers.store'), [
                'first_name' => 'John', 'last_name' => 'Smith',
                'congregation_id' => $congregation->id, 'departments' => [$department->id],
                'status' => 'waiting', 'allow_duplicate' => '1',
            ])
            ->assertRedirect(route('volunteers.index'));

        $this->assertSame(2, Volunteer::count());
    }

    public function test_same_name_in_different_congregation_is_not_a_duplicate(): void
    {
        $congA = Congregation::factory()->create();
        $congB = Congregation::factory()->create();
        $department = Department::factory()->create();
        Volunteer::factory()->for($congA)->create(['first_name' => 'John', 'last_name' => 'Smith']);

        $this->actingAs($this->manager())
            ->post(route('volunteers.store'), [
                'first_name' => 'John', 'last_name' => 'Smith',
                'congregation_id' => $congB->id, 'departments' => [$department->id], 'status' => 'waiting',
            ])
            ->assertRedirect(route('volunteers.index'));

        $this->assertSame(2, Volunteer::count());
    }
}
