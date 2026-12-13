<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_it_builds_boe_and_overseer_emails(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Ely', 'email' => 'boe@example.com']);
        $department = Department::factory()->create(['name' => 'Attendants']);
        $department->overseers()->create(['name' => 'Bro Anderson', 'email' => 'anderson@example.com']);
        $volunteer = Volunteer::factory()->for($congregation)->create(['first_name' => 'John', 'last_name' => 'Smith', 'status' => 'waiting']);
        $volunteer->departments()->attach($department);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bodies of Elders')
            ->assertSee('Ely')                              // congregation accordion
            ->assertSee('Attendants')                       // department accordion
            ->assertSee('John Smith (Attendants)', false)   // volunteer rendered into the list
            ->assertSee('Awaiting Approval')                // status heading
            ->assertSee('boe@example.com')                  // congregation email (To field)
            ->assertSee('Copy email address')               // To copy button aria-label
            ->assertSee('anderson@example.com')             // overseer recipient (To field)
            ->assertSee('Copy recipients')                  // overseer To copy aria-label
            ->assertSee('Copy subject')                     // subject copy aria-label
            ->assertSee('Email text')                       // body label (top-left)
            ->assertSee('Copy email text')                  // body copy aria-label
            ->assertSee('Volunteer approval request (Ely)')   // default BOE subject, congregation in parens
            ->assertSee('Volunteer status (Attendants)');     // default overseer subject, department in parens
    }

    public function test_unknown_congregation_is_flagged(): void
    {
        $department = Department::factory()->create();
        $volunteer = Volunteer::factory()->create(['congregation_id' => null]);
        $volunteer->departments()->attach($department);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Unknown congregation')
            ->assertSee('Assign congregations');
    }

    public function test_congregation_without_email_shows_a_disabled_to_field(): void
    {
        $congregation = Congregation::factory()->create(['email' => null]);
        $department = Department::factory()->create();
        $volunteer = Volunteer::factory()->for($congregation)->create();
        $volunteer->departments()->attach($department);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No email on file for this congregation.') // placeholder value in the To field
            ->assertSee('No email to copy');                       // disabled button aria-label
    }

    public function test_response_due_date_token_is_filled_from_settings(): void
    {
        Setting::set('response_due_date', '05/15/2026 10:00');
        $congregation = Congregation::factory()->create();
        $volunteer = Volunteer::factory()->for($congregation)->create();
        $volunteer->departments()->attach(Department::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('May 15'); // {{ response_due_date }} rendered from the setting
    }
}
