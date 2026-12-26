<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-045: departments, congregations, users, settings, activity, templates and share pages on Tailwind. */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true, 'two_factor_prompt_dismissed_at' => now()]);
    }

    public function test_converted_views_have_no_bootstrap_markup(): void
    {
        $views = [
            'departments/index', 'departments/create', 'departments/edit', 'departments/_form', 'departments/_overseer-row', 'departments/_share',
            'congregations/index', 'congregations/create', 'congregations/edit', 'congregations/_form',
            'users/index', 'users/create', 'users/edit', 'users/_form',
            'settings/edit', 'activity/index', 'templates/edit',
            'share/show', 'share/unlock', 'share/expired',
        ];
        foreach ($views as $view) {
            $source = file_get_contents(resource_path("views/{$view}.blade.php"));
            $this->assertDoesNotMatchRegularExpression('/data-bs-|style="|class="[^"]*(?<![\w:\[-])(btn|btn-[a-z-]+|form-control|form-select|form-check[a-z-]*|form-label|form-text|alert|alert-[a-z]+|card|card-[a-z]+|badge|row|col-\d+|col-(sm|md|lg|xl|xxl)-\d+|d-(none|flex|block|inline|grid)|text-body-secondary|text-bg-[a-z]+|visually-hidden[a-z-]*|modal[a-z-]*|navbar[a-z-]*|dropdown-(menu|item|toggle)|h[1-6]|table-(striped|responsive|hover|bordered)|g-\d)(?![\w-])/', $source, $view);
        }
    }

    public function test_overseer_rows_are_labelled_fieldsets_with_unique_remove_names(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $department->overseers()->createMany([['name' => 'Ann', 'email' => 'ann@example.com'], ['name' => 'Bob', 'email' => null]]);

        $html = $this->actingAs($this->admin)->get(route('departments.edit', $department))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        foreach ([0, 1] as $i) {
            $n = $i + 1;
            $this->assertMatchesRegularExpression('/<legend[^>]*>Overseer <span data-overseer-number>'.$n.'<\/span><\/legend>/', $html);
            $this->assertStringContainsString('<label for="overseers-'.$i.'-name"', $html);
            $this->assertStringContainsString('<label for="overseers-'.$i.'-email"', $html);
            $this->assertMatchesRegularExpression('/<input type="text" id="overseers-'.$i.'-name" name="overseers\['.$i.'\]\[name\]"/', $html);
            $this->assertMatchesRegularExpression('/data-remove-overseer[^>]*>Remove<span class="sr-only"> overseer <span data-overseer-number>'.$n.'<\/span><\/span><\/button>/', $html);
        }
        $this->assertStringContainsString('placeholder', $html); // passphrase field only…
        $this->assertStringNotContainsString('placeholder="Name"', $html); // …overseer fields have real labels now

        // The row template carries the same labels; JS fills the number.
        $template = substr($html, strpos($html, '<template id="overseer-row-template">'));
        $this->assertStringContainsString('<label for="overseers-__INDEX__-name"', $template);
        $this->assertStringContainsString('data-overseer-number></span>', $template);
        $this->assertStringContainsString('data-next-index="2"', $html);

        // The overseers group is a fieldset whose help (and error) is linked.
        $this->assertStringContainsString('aria-describedby="overseers-help"', $html);
    }

    public function test_overseer_errors_link_from_the_summary_to_the_field(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $department->overseers()->create(['name' => 'Ann']);

        $html = $this->actingAs($this->admin)->from(route('departments.edit', $department))->followingRedirects()
            ->put(route('departments.update', $department), [
                'name' => 'Parking',
                'version' => $department->version ?? null,
                'overseers' => [['name' => 'Ann', 'email' => ''], ['name' => '', 'email' => 'not-an-email']],
            ])->assertOk()->getContent();

        $this->assertStringContainsString('<a href="#overseers-1-name"', $html);
        $this->assertStringContainsString('<a href="#overseers-1-email"', $html);
        $this->assertMatchesRegularExpression('/id="overseers-1-name" name="overseers\[1\]\[name\]"[^>]*aria-describedby="overseers-1-name-error"[^>]*aria-invalid="true"/', $html);
        $this->assertStringContainsString('value="not-an-email"', $html);
    }

    /** Review A: rows 0 and 1 were removed in the browser, so only overseers[2] is posted. */
    public function test_errors_on_a_later_row_after_removing_earlier_rows_point_at_that_row(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $department->overseers()->create(['name' => 'Ann']);

        $html = $this->actingAs($this->admin)->from(route('departments.edit', $department))->followingRedirects()
            ->put(route('departments.update', $department), [
                'name' => 'Parking',
                'overseers' => [2 => ['name' => '', 'email' => 'only@example.com']],
            ])->assertOk()->getContent();

        $this->assertStringContainsString('<a href="#overseers-2-name"', $html);
        $this->assertStringNotContainsString('#overseers-0-name', $html);
        $this->assertStringNotContainsString('id="overseers-0-name"', $html);
        $this->assertMatchesRegularExpression('/id="overseers-2-name" name="overseers\[2\]\[name\]"[^>]*aria-describedby="overseers-2-name-error"[^>]*aria-invalid="true"/', $html);
        $this->assertStringContainsString('id="overseers-2-name-error"', $html);
        $this->assertMatchesRegularExpression('/<legend[^>]*>Overseer <span data-overseer-number>1<\/span>/', $html);
        $this->assertStringContainsString('data-next-index="3"', $html);
        $this->assertSame(['Ann'], $department->refresh()->overseers->pluck('name')->all()); // nothing saved
    }

    /** Review B: a blank first row is ignored; the error belongs to row 2 only. */
    public function test_a_blank_first_row_is_not_blamed_for_the_second_rows_error(): void
    {
        $html = $this->actingAs($this->admin)->from(route('departments.create'))->followingRedirects()
            ->post(route('departments.store'), [
                'name' => 'Ushers',
                'overseers' => [['name' => '', 'email' => ''], ['name' => '', 'email' => 'bob@example.com']],
            ])->assertOk()->getContent();

        $this->assertStringContainsString('<a href="#overseers-1-name"', $html);
        $this->assertStringNotContainsString('<a href="#overseers-0-name"', $html);
        $this->assertMatchesRegularExpression('/id="overseers-1-name" name="overseers\[1\]\[name\]"[^>]*aria-invalid="true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="overseers-0-name"[^>]*aria-invalid/', $html);
        $this->assertStringContainsString('value="bob@example.com"', $html);
    }

    public function test_rows_with_gaps_are_saved_in_order(): void
    {
        $this->actingAs($this->admin)->post(route('departments.store'), [
            'name' => 'Ushers',
            'overseers' => [0 => ['name' => '', 'email' => ''], 3 => ['name' => 'Cy', 'email' => ''], 5 => ['name' => 'Di', 'email' => 'di@example.com']],
        ])->assertRedirect();

        $department = Department::where('name', 'Ushers')->firstOrFail();
        $this->assertSame([['Cy', null], ['Di', 'di@example.com']], $department->overseers()->orderBy('id')->get()->map(fn ($o) => [$o->name, $o->email])->all());
    }

    public function test_share_section_is_a_labelled_card_with_named_controls(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('b', 48), 'share_token_created_at' => now()]);

        $html = $this->actingAs($this->admin)->get(route('departments.edit', $department))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<section\s+aria-labelledby="share-link-title"/', $html);
        $this->assertMatchesRegularExpression('/<h2 id="share-link-title"[^>]*>Shareable overseer link<\/h2>/', $html);
        $this->assertStringContainsString('aria-label="Copy share link"', $html);
        $this->assertStringContainsString('<label for="share-link-url"', $html);
        $this->assertStringContainsString('Save<span class="sr-only"> passphrase</span>', $html);
        $this->assertStringContainsString('Save<span class="sr-only"> expiry date</span>', $html);
        $this->assertStringContainsString('>Rotate link</button>', $html);
        $this->assertStringContainsString('>Revoke link</button>', $html);
    }

    public function test_share_page_hides_the_status_symbol_in_headings_but_emails_keep_it(): void
    {
        $volunteer = Volunteer::factory()->for(Congregation::factory())->create(['status' => 'approved']);
        $icon = config('ivs.statuses.approved.icon');

        $generator = app(EmailGenerator::class);
        $email = $generator->volunteerListHtml(collect([$volunteer]));
        $share = $generator->volunteerListHtml(collect([$volunteer]), withDepartments: false, groupHeadingLevel: 2);

        $this->assertStringContainsString('>'.$icon.' Approved</p>', $email);
        $this->assertStringNotContainsString('aria-hidden', $email);
        $this->assertStringContainsString('><span aria-hidden="true">'.$icon.'</span> Approved</h2>', $share);
    }

    public function test_share_page_list_follows_the_theme_with_one_h1(): void
    {
        $department = Department::factory()->create(['name' => 'Parking', 'share_token' => str_repeat('c', 48), 'share_token_created_at' => now()]);
        $department->volunteers()->attach(Volunteer::factory()->for(Congregation::factory())->create(['status' => 'waiting']));

        $html = $this->get(route('share.show', $department->share_token))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        // Since T-120 the list follows the theme (dark colours mapped in app.css), no light island.
        $this->assertMatchesRegularExpression('/<div class="email-text[^"]*bg-white[^"]*text-gray-900[^"]*dark:bg-gray-900 dark:text-gray-100[^"]*" data-share-view-panel="list"/', $html);
        // Since T-107 the page has the theme pre-paint script and its own module (public.js:
        // theme switcher + list/table toggle + email copy), not app.js.
        preg_match_all('/<script\b[^>]*>/', $html, $scripts);
        $this->assertCount(2, $scripts[0]);
        $this->assertStringContainsString("localStorage.getItem('theme')", $html);
        $this->assertMatchesRegularExpression('/src="[^"]*public[^"]*\.js"/', $scripts[0][1]);
        $this->assertStringNotContainsString('/app-', $scripts[0][1]);
    }

    public function test_index_pages_use_captioned_tables_with_row_headers_and_unique_actions(): void
    {
        // Names with an apostrophe, an accent and an ampersand on every page, plus the admin's
        // random Faker name. Labels are plain text; Blade escapes them, so compare with e().
        Congregation::factory()->create(['name' => "St. Mary's"]);
        Department::factory()->create(['name' => 'Sound & Vidéo']);
        $user = User::factory()->create(['name' => "Renée O'Kon & Sons"]);

        $pages = [
            route('congregations.index') => ['Congregations', "Edit St. Mary's", "Delete St. Mary's"],
            route('departments.index') => ['Departments', 'Edit Sound & Vidéo', 'Delete Sound & Vidéo'],
            route('users.index') => ['Users', 'Edit '.$this->admin->name, "Edit {$user->name}", "Delete {$user->name}"],
        ];
        foreach ($pages as $url => $expected) {
            $caption = array_shift($expected);
            $labels = $expected;
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<caption id="[a-z-]+-caption" class="sr-only">\s*'.$caption.'\s*<\/caption>/', $html, $url);
            $this->assertStringContainsString('<th scope="row"', $html, $url);
            foreach ($labels as $label) {
                $this->assertSame(1, substr_count($html, 'aria-label="'.e($label).'"'), $label);
            }
        }
    }

    public function test_forms_use_labelled_components(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('users.create'))->assertOk()
            ->assertSee('<label for="password"', false)
            ->assertSee('<input type="checkbox" id="is_admin" name="is_admin" value="1"', false)
            ->assertSee('aria-describedby="is_admin-help"', false);

        $this->get(route('settings.edit'))->assertOk()
            ->assertSee('aria-describedby="timezone-help"', false)
            ->assertSee('aria-describedby="response_due_date-help"', false)
            ->assertSee('<code class="', false);

        $this->get(route('templates.edit'))->assertOk()
            ->assertSee('aria-labelledby="template-boe-title"', false)
            ->assertSee('data-template="boe"', false)
            ->assertSee('role="group" aria-labelledby="boe-tokens-label" aria-describedby="boe-tokens-help"', false)
            ->assertSee('<label for="boe_subject"', false);
    }
}
