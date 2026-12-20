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

    // --- visibility of user-account entries (D-005) ---

    /** One entry each for a volunteer, department, congregation and user account. */
    private function seedMixedActivity(User $actor): void
    {
        $this->actingAs($actor);

        Volunteer::create(['first_name' => 'Vera', 'last_name' => 'Visible', 'status' => 'waiting']);
        Department::factory()->create(['name' => 'Visible Dept']);
        Congregation::factory()->create(['name' => 'Visible Cong']);

        $account = User::factory()->create(['name' => 'Hidden Account', 'email' => 'hidden.account@example.com']);
        $account->update(['is_admin' => true]);

        // A manual entry with a User subject, like the 2FA events.
        activity()->performedOn($account)->causedBy($actor)->event('updated')->log('enabled two-factor authentication');
    }

    public function test_non_admins_see_content_changes_but_no_user_account_entries(): void
    {
        $staff = User::factory()->create(['name' => 'Staff Sam', 'email' => 'staff.sam@example.com', 'is_admin' => false]);
        $this->seedMixedActivity($staff);

        $this->actingAs($staff)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Vera Visible')
            ->assertSee('Visible Dept')
            ->assertSee('Visible Cong')
            ->assertSee('Staff Sam')                       // "who" stays visible, by name
            ->assertDontSee('staff.sam@example.com')        // ...but never the email
            ->assertDontSee('Hidden Account')
            ->assertDontSee('hidden.account@example.com')
            ->assertDontSee('is admin')
            ->assertDontSee('enabled two-factor authentication', false);
    }

    public function test_admins_see_every_entry_including_user_accounts(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Ada', 'is_admin' => true]);
        $this->seedMixedActivity($admin);

        $this->actingAs($admin)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Vera Visible')
            ->assertSee('Visible Dept')
            ->assertSee('Visible Cong')
            ->assertSee('Hidden Account')
            ->assertSee('hidden.account@example.com')
            ->assertSee('Enabled two-factor authentication');
    }

    public function test_subjectless_entries_stay_visible_to_non_admins(): void
    {
        $staff = User::factory()->create(['is_admin' => false]);
        activity()->log('imported volunteers');

        $this->actingAs($staff)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Imported volunteers');
    }

    public function test_non_admin_sees_a_plain_empty_message_when_only_user_entries_exist(): void
    {
        $staff = User::factory()->create(['is_admin' => false]);
        Activity::query()->delete();
        $other = User::factory()->create(['name' => 'Only Users']);
        $other->update(['name' => 'Only Users Renamed']);

        $this->actingAs($staff)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('No changes yet.')
            ->assertDontSee('<table', false)
            ->assertDontSee('Only Users');
    }

    public function test_entries_made_in_the_same_second_are_listed_newest_first(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $department = Department::factory()->create();

        $this->travelTo(now()->startOfSecond());
        foreach (['first entry', 'second entry', 'third entry'] as $description) {
            activity()->performedOn($department)->causedBy($user)->event('updated')->log($description);
        }

        $this->actingAs($user)->get(route('activity.index'))
            ->assertOk()
            ->assertSeeInOrder(['Third entry', 'Second entry', 'First entry']);
    }
}
