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

    // --- unknown congregation group (T-028) ---

    public function test_unknown_congregation_lists_volunteers_with_edit_links_instead_of_an_email(): void
    {
        $attendants = Department::factory()->create(['name' => 'Attendants']);
        $parking = Department::factory()->create(['name' => 'Parking']);
        $sean = Volunteer::factory()->create(['first_name' => 'Sean', 'last_name' => "O'Brien", 'congregation_id' => null, 'status' => 'waiting']);
        $sean->departments()->attach([$attendants->id, $parking->id]); // two departments, still listed once
        $ana = Volunteer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Abbott', 'congregation_id' => null]);

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $start = strpos($html, 'Unknown congregation');
        $this->assertNotFalse($start);
        $section = substr($html, $start, strpos($html, '</div>', strpos($html, 'list-group', $start)) - $start);

        // Count badge, explanation, a real list.
        $this->assertStringContainsString('Assign congregations (2)', $section);
        $this->assertStringContainsString("These volunteers have no congregation. Add one so they're included in the emails.", $section);
        $this->assertSame(2, substr_count($section, '<li class="list-group-item'));

        // Each volunteer once, escaped, with an edit link named after them and a decorative icon.
        $editUrl = fn (Volunteer $v) => route('volunteers.edit', ['volunteer' => $v, 'return' => '/?open=unknown']);
        $this->assertSame(1, substr_count($section, 'href="'.$editUrl($sean).'"'));
        $this->assertSame(1, substr_count($section, 'href="'.$editUrl($ana).'"'));
        $this->assertStringContainsString('<span class="visually-hidden">Edit O&#039;Brien, Sean</span>', $section);
        $this->assertStringContainsString('<span class="visually-hidden">Edit Abbott, Ana</span>', $section);
        $this->assertStringContainsString('aria-hidden="true"', $section);
        $this->assertStringContainsString('(Attendants, Parking)', $section);
        $this->assertStringNotContainsString("O'Brien", $html); // never unescaped

        // No email template for this group.
        $this->assertStringNotContainsString('Copy subject', $section);
        $this->assertStringNotContainsString('email-text', $section);
        $this->assertStringNotContainsString('Volunteer approval request', $section);
    }

    public function test_unknown_congregation_group_is_hidden_when_every_volunteer_has_one(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Ely']);
        Volunteer::factory()->for($congregation)->create();

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Volunteer approval request (Ely)')
            ->assertDontSee('Unknown congregation')
            ->assertDontSee('Assign congregations');
    }

    public function test_known_congregations_still_get_their_email_next_to_the_unknown_list(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Ely', 'email' => 'boe@example.com']);
        Volunteer::factory()->for($congregation)->create(['first_name' => 'John', 'last_name' => 'Smith']);
        Volunteer::factory()->create(['first_name' => 'No', 'last_name' => 'Cong', 'congregation_id' => null]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Unknown congregation', 'Cong, No', 'Ely', 'boe@example.com', 'Volunteer approval request (Ely)', 'John Smith']);
    }

    public function test_open_unknown_expands_only_the_unknown_group(): void
    {
        Volunteer::factory()->create(['congregation_id' => null]);
        Volunteer::factory()->for(Congregation::factory()->create(['name' => 'Ely']))->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard', ['open' => 'unknown']))
            ->assertOk()
            ->assertSee('<div id="boe-0" class="accordion-collapse collapse  show "', false)
            ->assertSee('aria-expanded="true" aria-controls="boe-0"  autofocus', false) // T-036: focus returns to the group
            ->assertSee('aria-expanded="false" aria-controls="boe-1"', false);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('aria-expanded="true"', false)
            ->assertDontSee('autofocus', false);
    }
}
