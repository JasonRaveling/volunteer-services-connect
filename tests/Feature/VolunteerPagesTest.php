<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EditLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tailwind migration phase 4b (T-043): the volunteer pages' markup contracts. */
class VolunteerPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_the_filters_are_a_labelled_search_form(): void
    {
        Department::factory()->create(['name' => 'Parking']);

        $html = $this->actingAs($this->user)->get(route('volunteers.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<form method="GET" role="search" aria-label="Filter volunteers"', $html);
        // A-10: each filter has a visible label tied to it.
        $this->assertMatchesRegularExpression('/<label for="q"[^>]*>Search by name<\/label>\s*<input type="search" id="q" name="q"/', $html);
        $this->assertMatchesRegularExpression('/<label for="status"[^>]*>Status<\/label>/', $html);
        $this->assertMatchesRegularExpression('/<label for="department"[^>]*>Department<\/label>/', $html);
        $this->assertStringContainsString('>Filter</button>', $html);
        $this->assertStringNotContainsString('Clear filters', $html);

        $this->actingAs($this->user)->get(route('volunteers.index', ['q' => 'x']))
            ->assertSee('Clear filters')
            ->assertSee('value="x"', false);
    }

    public function test_the_list_is_a_captioned_table_with_row_headers_badges_and_unique_actions(): void
    {
        Volunteer::factory()->create(['first_name' => 'Sean', 'last_name' => "O'Brien", 'status' => 'approved']);
        Volunteer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Abbott', 'status' => 'denied']);

        $html = $this->actingAs($this->user)->get(route('volunteers.index'))->assertOk()->getContent();

        $this->assertStringContainsString('role="region" aria-labelledby="volunteers-table-caption" tabindex="0"', $html);
        $this->assertStringContainsString('<caption id="volunteers-table-caption" class="sr-only">Volunteers</caption>', $html);
        $this->assertMatchesRegularExpression('/<th scope="row"[^>]*>Sean O&#039;Brien<\/th>/', $html);
        $this->assertMatchesRegularExpression('/<th scope="col"[^>]*><span class="sr-only">Actions<\/span><\/th>/', $html);
        $this->assertStringContainsString('aria-label="Edit Sean O&#039;Brien"', $html);
        $this->assertStringContainsString('aria-label="Delete Ana Abbott"', $html);
        $this->assertStringContainsString('data-confirm="Delete Sean O&#039;Brien?"', $html);
        // Badges: text plus tint, success / danger variants.
        $this->assertMatchesRegularExpression('/bg-green-50[^"]*">\s*<svg[^>]*icon-status-approved[^>]*>.*?<\/svg>\s*Approved/s', $html);
        $this->assertMatchesRegularExpression('/bg-red-50[^"]*">\s*<svg[^>]*icon-status-denied[^>]*>.*?<\/svg>\s*Not Approved/s', $html);
    }

    public function test_pagination_is_a_named_nav_with_text_links_and_the_current_page(): void
    {
        Volunteer::factory()->count(30)->create();

        $first = $this->actingAs($this->user)->get(route('volunteers.index', ['status' => 'waiting']))->getContent();
        $this->assertStringContainsString('<nav aria-label="Pagination"', $first);
        $this->assertMatchesRegularExpression('/<span class="[^"]*" aria-current="page"><span class="sr-only">Page <\/span>1<\/span>/', $first);
        $this->assertMatchesRegularExpression('/<span class="[^"]*" aria-disabled="true">.*?Previous<\/span>/s', $first);
        // The filter survives in the page links.
        $this->assertMatchesRegularExpression('/<a href="[^"]*status=waiting[^"]*page=2" rel="next"[^>]*>Next/', $first);

        $this->actingAs($this->user)->get(route('volunteers.index', ['page' => 2]))
            ->assertSee('rel="prev"', false)
            ->assertSee('Page 2 of 2');
    }

    public function test_the_form_uses_labelled_fields_a_departments_fieldset_and_an_error_summary(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);

        $html = $this->actingAs($this->user)->get(route('volunteers.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<label for="first_name"[^>]*>First name<\/label>\s*<input type="text" id="first_name" name="first_name"/', $html);
        $this->assertMatchesRegularExpression('/<fieldset id="departments"[^>]*>\s*<legend[^>]*>\s*Departments <span[^>]*>\(required\)<\/span>/', $html);
        $this->assertStringContainsString('id="dept-'.$department->id.'"', $html);
        $this->assertMatchesRegularExpression('/<textarea id="notes_public" name="notes_public"\s+aria-describedby="notes_public-help"/', $html);

        $this->from(route('volunteers.create'))->post(route('volunteers.store'), ['first_name' => '', 'last_name' => 'X', 'status' => 'waiting']);
        $html = $this->get(route('volunteers.create'))->getContent();

        $this->assertStringContainsString("There's a problem", $html);
        $this->assertStringContainsString('<a href="#first_name"', $html);
        // The departments error links to the first checkbox and describes the group.
        $this->assertStringContainsString('<a href="#dept-'.$department->id.'"', $html);
        $this->assertMatchesRegularExpression('/<fieldset id="departments"[^>]*aria-describedby="departments-error"/', $html);
        $this->assertMatchesRegularExpression('/aria-describedby="first_name-error"\s+aria-invalid="true"/', $html);
    }

    public function test_quick_add_is_a_dialog_with_its_own_form_outside_the_volunteer_form(): void
    {
        $html = $this->actingAs($this->user)->get(route('volunteers.create'))->assertOk()->getContent();

        $this->assertStringContainsString('data-dialog-open="congregation-quick-add" aria-haspopup="dialog" aria-label="Add a congregation"', $html);
        $this->assertMatchesRegularExpression('/<dialog id="congregation-quick-add" aria-labelledby="congregation-quick-add-title"[^>]*data-url="[^"]*\/congregations"/', $html);
        $this->assertStringContainsString('<form id="congregation-quick-add-form"', $html);
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*form="congregation-quick-add-form"[^>]*data-quick-add-save/', $html);
        $this->assertMatchesRegularExpression('/<input type="text" id="quick-cong-name" name="quick_cong_name"\s+aria-describedby="quick-cong-error"/', $html);
        $this->assertStringContainsString('aria-label="Close dialog"', $html);

        // A-25: the dialog comes after the volunteer form has closed.
        $volunteerFormEnd = strpos($html, '</form>', strpos($html, 'action="'.route('volunteers.store').'"'));
        $this->assertGreaterThan($volunteerFormEnd, strpos($html, '<dialog id="congregation-quick-add"'));
    }

    public function test_edit_lock_alerts_use_the_components(): void
    {
        $holder = User::factory()->create(['name' => 'Holly Holder']);
        $admin = User::factory()->create(['is_admin' => true]);
        $volunteer = Volunteer::factory()->create();
        app(EditLockService::class)->acquire($volunteer, $holder);

        $html = $this->actingAs($admin)->get(route('volunteers.edit', $volunteer))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/bg-amber-50[^>]*>.*?<strong>Holly Holder<\/strong> has been editing this since/s', $html);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*data-force-unlock="data-force-unlock">Force unlock<\/button>/', $html);
        $this->assertMatchesRegularExpression('/<fieldset[^>]*disabled/', $html);
        $this->assertStringContainsString('<div data-edit-lock-lost role="alert"></div>', $html);
        $this->assertMatchesRegularExpression('/<template id="edit-lock-lost-message">.*?data-edit-lock-reload="data-edit-lock-reload">Reload page<\/button>/s', $html);
    }

    public function test_the_volunteer_views_contain_no_bootstrap_markup(): void
    {
        foreach (['index', 'create', 'edit', '_form'] as $view) {
            $source = file_get_contents(resource_path("views/volunteers/{$view}.blade.php"));
            $this->assertDoesNotMatchRegularExpression('/data-bs-|style="|class="[^"]*(?<![\w:\[-])(btn|btn-[a-z-]+|form-control|form-select|form-check[a-z-]*|form-label|form-text|alert|alert-[a-z]+|card|card-[a-z]+|badge|row|col-\d+|col-(sm|md|lg|xl|xxl)-\d+|d-(none|flex|block|inline|grid)|text-body-secondary|text-bg-[a-z]+|visually-hidden[a-z-]*|modal[a-z-]*|navbar[a-z-]*|dropdown-(menu|item|toggle)|h[1-6]|table-(striped|responsive|hover|bordered)|g-\d)(?![\w-])/', $source, $view);
        }

        $partial = file_get_contents(resource_path('views/partials/edit-lock.blade.php'));
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*(?<![\w:\[-])(btn|alert)(?![\w-])/', $partial);
    }

    public function test_stale_quick_add_congregation_id_still_selects(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Hall A']);

        $this->actingAs($this->user)->get(route('volunteers.create'))
            ->assertSee('<option value="'.$congregation->id.'" >Hall A</option>', false);
    }
}
