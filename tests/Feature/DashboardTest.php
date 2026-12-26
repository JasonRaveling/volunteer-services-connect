<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $section = substr($html, $start, strpos($html, '</ul>', $start) - $start);

        // Count badge, explanation, a real list.
        $this->assertStringContainsString('Assign congregations (2)', $section);
        $this->assertStringContainsString("These volunteers have no congregation. Add one so they're included in the emails.", $section);
        $this->assertStringContainsString('<ul role="list"', $section);
        $this->assertSame(2, substr_count($section, '<li '));

        // Each volunteer once, escaped, with an edit link named after them and a decorative icon.
        $editUrl = fn (Volunteer $v) => route('volunteers.edit', ['volunteer' => $v, 'return' => '/?open=unknown']);
        $this->assertSame(1, substr_count($section, 'href="'.$editUrl($sean).'"'));
        $this->assertSame(1, substr_count($section, 'href="'.$editUrl($ana).'"'));
        $this->assertStringContainsString('aria-label="Edit O&#039;Brien, Sean"', $section);
        $this->assertStringContainsString('aria-label="Edit Abbott, Ana"', $section);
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
            ->assertSee('<div id="boe-0" role="region" aria-labelledby="boe-0-button" data-state="open"', false)
            ->assertSee('aria-expanded="true" aria-controls="boe-0" data-disclosure="accordion"  autofocus', false) // T-036: focus returns to the group
            ->assertSee('aria-expanded="false" aria-controls="boe-1" data-disclosure="accordion"', false)
            ->assertSee('<div id="boe-1" role="region" aria-labelledby="boe-1-button" data-state="closed"  hidden', false);

        // Only the page content counts: the layout's closed dialogs (About) carry their own
        // autofocus, which applies when they open (T-041).
        $main = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $main = substr($main, strpos($main, '<main'), strpos($main, '</main>') - strpos($main, '<main'));
        $this->assertStringNotContainsString('aria-expanded="true"', $main);
        $this->assertStringNotContainsString('autofocus', $main);
    }

    /** T-044: Tailwind markup keeps the ARIA patterns and gives every copy button a unique name. */
    public function test_dashboard_structure_tabs_accordion_and_unique_copy_names(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely', 'email' => 'boe@example.com']);
        $hall = Congregation::factory()->create(['name' => 'Hall A', 'email' => null]);
        $department = Department::factory()->create(['name' => 'Attendants']);
        $department->overseers()->create(['name' => 'Bro Anderson', 'email' => 'anderson@example.com']);
        foreach ([$ely, $hall] as $congregation) {
            Volunteer::factory()->for($congregation)->create()->departments()->attach($department);
        }

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        // One h1; the accordion headings sit below it as h2s.
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertMatchesRegularExpression('/<h1 [^>]*>Emails<\/h1>/', $html);
        $this->assertMatchesRegularExpression('/<h2 class="m-0">\s*<button type="button" id="boe-0-button" aria-expanded="false" aria-controls="boe-0" data-disclosure="accordion"/', $html);

        // Tabs: roving tabindex, only the first panel shown.
        $this->assertStringContainsString('role="tablist" aria-label="Email type" data-tabs', $html);
        $this->assertStringContainsString('role="tab" id="boe-tab" aria-controls="boe-pane" aria-selected="true" tabindex="0"', $html);
        $this->assertStringContainsString('role="tab" id="overseer-tab" aria-controls="overseer-pane" aria-selected="false" tabindex="-1"', $html);
        $this->assertStringContainsString('role="tabpanel" id="boe-pane" aria-labelledby="boe-tab" tabindex="0" ', $html);
        $this->assertMatchesRegularExpression('/role="tabpanel" id="overseer-pane" aria-labelledby="overseer-tab" tabindex="0"\s+hidden/', $html);
        $this->assertSame(3, substr_count($html, 'data-disclosure="accordion"')); // 2 congregations + 1 department
        $this->assertMatchesRegularExpression('/<div\s+data-accordion[^>]*id="boe-accordion"/', $html); // one open at a time

        // Unique copy-button names and field ids per group.
        foreach (['Copy email address for Ely', 'Copy subject for Ely', 'Copy email text for Ely',
            'No email to copy for Hall A', 'Copy subject for Hall A', 'Copy email text for Hall A',
            'Copy recipients for Attendants', 'Copy subject for Attendants', 'Copy email text for Attendants'] as $name) {
            $this->assertSame(1, substr_count($html, 'aria-label="'.$name.'"'), $name);
        }
        $this->assertMatchesRegularExpression('/data-copy-text="" aria-label="No email to copy for Hall A"\s+disabled/', $html);
        preg_match_all('/<input type="text" id="([^"]+)"/', $html, $ids);
        $this->assertCount(6, $ids[1]);
        $this->assertSame($ids[1], array_unique($ids[1]));
        $this->assertStringContainsString('<label for="boe-0-to"', $html);

        // The email body follows the theme (T-120: dark colours mapped in app.css).
        $this->assertSame(3, substr_count($html, '<div class="email-text bg-white p-4 text-gray-900 dark:bg-gray-900 dark:text-gray-100">'));

        // No Bootstrap tab/collapse wiring left.
        $main = substr($html, strpos($html, '<main'), strpos($html, '</main>') - strpos($html, '<main'));
        $this->assertStringNotContainsString('data-bs-', $main);
    }

    /** @return array<string, array{0: ?string, 1: string}> stored format => expected due date */
    public static function dueDateFormats(): array
    {
        return [
            'default (none saved)' => [null, 'May 15'],
            'European, no year' => ['j F', '15 May'],
            'European numeric' => ['d/m/Y', '15/05/2026'],
            'with a time, as entered (no timezone shift)' => ['d.m.Y H:i', '15.05.2026 10:00'],
            'US with time' => ['M j, Y g:ia', 'May 15, 2026 10:00am'],
            'empty falls back' => ['', 'May 15'],
            'unknown falls back' => ['totally-made-up', 'May 15'],
        ];
    }

    #[DataProvider('dueDateFormats')]
    public function test_response_due_date_uses_its_own_format_setting(?string $format, string $expected): void
    {
        // T-058: {{ response_due_date }} follows response_due_date_format, not time_format.
        Setting::set('response_due_date', '2026-05-15T10:00');
        Setting::set('timezone', 'Pacific/Auckland'); // must not shift the due date
        Setting::set('time_format', 'Y-m-d');
        if ($format !== null) {
            Setting::set('response_due_date_format', $format);
        }
        $congregation = Congregation::factory()->create();
        Volunteer::factory()->for($congregation)->create();
        $department = Department::factory()->create();
        $department->volunteers()->attach(Volunteer::factory()->for($congregation)->create());
        $user = User::factory()->create();
        EmailTemplate::where('user_id', $user->id)->delete();
        foreach (['boe', 'overseer'] as $type) {
            EmailTemplate::create(['user_id' => $user->id, 'type' => $type, 'subject' => 'Due {{ response_due_date }}', 'body_html' => '<p>Reply by {{ response_due_date }}.</p>']);
        }

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Reply by '.$expected.'.', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'Reply by '.$expected.'.')); // elders and overseer emails
        $this->assertStringContainsString('value="Due '.e($expected).'"', $html);
    }
}
