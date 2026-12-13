<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get(route('activity.index'))->assertRedirect(route('login'));
    }

    public function test_model_changes_are_logged_with_the_causer(): void
    {
        $user = User::factory()->create(['name' => 'Acting User']);
        $this->actingAs($user);

        $volunteer = Volunteer::create(['first_name' => 'Log', 'last_name' => 'Me', 'status' => 'waiting']);
        $volunteer->update(['status' => 'approved']);
        $volunteer->delete();

        $descriptions = Activity::where('subject_type', Volunteer::class)
            ->where('subject_id', $volunteer->id)
            ->pluck('description');

        $this->assertTrue($descriptions->contains('created'));
        $this->assertTrue($descriptions->contains('updated'));
        $this->assertTrue($descriptions->contains('deleted'));

        // The most recent entry (the delete) is attributed to the acting user.
        $this->assertSame($user->id, Activity::latest('id')->first()->causer_id);
    }

    public function test_activity_page_shows_recent_changes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volunteer::create(['first_name' => 'Jane', 'last_name' => 'Doe', 'status' => 'waiting']);

        $this->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Jane Doe')
            ->assertSee('Created');
    }

    public function test_the_change_set_is_rendered(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $volunteer = Volunteer::create(['first_name' => 'Change', 'last_name' => 'Set', 'status' => 'waiting']);
        $volunteer->update(['status' => 'approved']);

        // The Changes column must show the actual old -> new values, not be empty.
        $this->get(route('activity.index'))
            ->assertOk()
            ->assertSee('approved') // new value
            ->assertSee('waiting'); // old value
    }

    public function test_passwords_are_never_logged(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        $user = User::factory()->create();
        $user->update(['password' => bcrypt('brand-new-secret')]);

        foreach (Activity::where('subject_type', User::class)->get() as $activity) {
            $this->assertStringNotContainsString('password', $activity->properties->toJson());
            $this->assertStringNotContainsString('password', $activity->attribute_changes?->toJson() ?? '');
        }
    }

    public function test_department_membership_changes_are_logged_on_update(): void
    {
        $user = User::factory()->create();
        $attendants = Department::factory()->create(['name' => 'Attendants']);
        $security = Department::factory()->create(['name' => 'Security']);

        $volunteer = Volunteer::factory()->create();
        $volunteer->departments()->attach($attendants);

        // A real edit (not a create): swap Attendants -> Security.
        $volunteer->fresh()->syncDepartments([$security->id], $user);

        $activity = Activity::where('subject_type', Volunteer::class)->latest('id')->first();
        $this->assertSame('updated', $activity->description);
        $this->assertSame($user->id, $activity->causer_id);
        $this->assertContains('Security', $activity->properties->get('added', []));
        $this->assertContains('Attendants', $activity->properties->get('removed', []));
    }

    public function test_initial_department_assignment_on_create_is_not_double_logged(): void
    {
        $user = User::factory()->create();
        $department = Department::factory()->create();

        $volunteer = Volunteer::create(['first_name' => 'New', 'last_name' => 'Vol', 'status' => 'waiting']);
        $volunteer->syncDepartments([$department->id], $user); // wasRecentlyCreated -> not logged

        $deptLogs = Activity::where('subject_type', Volunteer::class)->get()
            ->filter(fn ($a) => $a->properties->has('added'));
        $this->assertCount(0, $deptLogs);
    }

    public function test_activity_log_shows_congregation_name_not_id(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $ely = Congregation::factory()->create(['name' => 'Ely']);
        $duluth = Congregation::factory()->create(['name' => 'Duluth']);

        $volunteer = Volunteer::factory()->for($ely)->create(['status' => 'waiting']);
        $volunteer->update(['congregation_id' => $duluth->id]);

        $this->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Duluth')                // new congregation, by name
            ->assertSee('Ely')                   // old congregation, by name
            ->assertDontSee('congregation_id');  // raw FK field name not shown
    }
}
