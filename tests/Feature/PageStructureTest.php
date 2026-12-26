<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\PageTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** T-030 (A-07, A-08, A-09, A-17): titles, skip link, one h1, landmarks. */
class PageStructureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function assertStructure(TestResponse $response, string $title, bool $appLayout = true): string
    {
        $html = $response->assertOk()->getContent();

        $this->assertStringContainsString('<title>'.e($title).'</title>', $html);
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "Exactly one <h1> on \"{$title}\".");
        $this->assertMatchesRegularExpression('/<main id="main"[^>]*>/', $html);
        $this->assertStringContainsString('<header', $html);
        $this->assertStringContainsString('<footer', $html);

        if ($appLayout) {
            $this->assertStringContainsString('<nav', $html);
            // The skip link is the first focusable element in <body>.
            $body = substr($html, strpos($html, '<body'));
            $this->assertMatchesRegularExpression('/^<body[^>]*>\s*(\{\{--.*?--\}\}\s*)?<a class="[^"]*(?<![\w:-])sr-only\b[^"]*\bfocus:not-sr-only\b[^"]*" href="#main">Skip to main content<\/a>/s', $body);
            $this->assertMatchesRegularExpression('/<main id="main"[^>]*\stabindex="-1"/', $html);
        }

        return $html;
    }

    /** The header's main-nav panel: the link list (if any) comes first, then the tools list. */
    private function navListCount(string $html): int
    {
        $start = strpos($html, '<div id="main-nav"');
        $this->assertNotFalse($start);
        $panel = substr($html, $start, strpos($html, 'id="theme-menu"', $start) - $start);

        return substr_count($panel, '<ul role="list"');
    }

    public function test_the_header_has_no_empty_link_list(): void
    {
        // T-075: signed out and during forced 2FA set-up there are no nav links, so no list.
        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertSame(1, $this->navListCount($html), 'Only the theme/About list when signed out.');

        config(['ivs.two_factor.required' => 'admins']);
        $html = $this->actingAs($this->admin)->get(route('profile.two-factor.start'))->assertOk()->getContent();
        $this->assertSame(1, $this->navListCount($html), 'Only the tools list during forced set-up.');
        $this->assertStringNotContainsString('aria-current="page"', $html);

        config(['ivs.two_factor.required' => 'off']);
        $html = $this->get(route('volunteers.index'))->assertOk()->getContent();
        $this->assertSame(2, $this->navListCount($html));
        $this->assertMatchesRegularExpression('/<ul role="list"[^>]*>\s*<li class="lg:flex">\s*<a href="[^"]+"/', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"\s*>Volunteers<\/a>/', $html);
    }

    public function test_guest_pages(): void
    {
        $this->assertStructure($this->get(route('login')), 'Log in – VS Connect');
        $this->assertStructure($this->get(route('password.request')), 'Forgot password – VS Connect');
        $this->assertStructure($this->get(route('password.reset', 'some-token')), 'Choose a new password – VS Connect');
    }

    public function test_app_pages(): void
    {
        $volunteer = Volunteer::factory()->create();
        $department = Department::factory()->create();
        $congregation = Congregation::factory()->create();
        $other = User::factory()->create();

        $pages = [
            ['dashboard', [], 'Emails – VS Connect'],
            ['volunteers.index', [], 'Volunteers – VS Connect'],
            ['volunteers.create', [], 'Add volunteer – Volunteers – VS Connect'],
            ['volunteers.edit', [$volunteer], 'Edit volunteer – Volunteers – VS Connect'],
            ['departments.index', [], 'Departments – VS Connect'],
            ['departments.create', [], 'Add department – Departments – VS Connect'],
            ['departments.edit', [$department], 'Edit department – Departments – VS Connect'],
            ['departments.show', [$department], $department->name.' – Departments – VS Connect'],
            ['congregations.index', [], 'Congregations – VS Connect'],
            ['congregations.create', [], 'Add congregation – Congregations – VS Connect'],
            ['congregations.edit', [$congregation], 'Edit congregation – Congregations – VS Connect'],
            ['congregations.show', [$congregation], $congregation->name.' – Congregations – VS Connect'],
            ['activity.index', [], 'Activity log – VS Connect'],
            ['templates.edit', [], 'Email templates – VS Connect'],
            ['settings.edit', [], 'Settings – VS Connect'],
            ['users.index', [], 'Users – VS Connect'],
            ['users.create', [], 'Add user – Users – VS Connect'],
            ['users.edit', [$other], 'Edit user – Users – VS Connect'],
            ['profile.edit', [], 'Profile – VS Connect'],
        ];

        foreach ($pages as [$name, $params, $title]) {
            $this->assertStructure($this->actingAs($this->admin)->get(route($name, $params)), $title);
        }
    }

    public function test_password_confirm_and_two_factor_setup_pages(): void
    {
        $this->assertStructure(
            $this->actingAs($this->admin)->get(route('password.confirm')),
            'Confirm your password – VS Connect'
        );

        $this->assertStructure(
            $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get(route('profile.two-factor.setup')),
            'Set up an authenticator app – Profile – VS Connect'
        );
    }

    public function test_share_pages_have_landmarks_titles_and_group_headings(): void
    {
        $department = Department::factory()->create(['name' => "O'Hare Parking", 'share_token' => str_repeat('a', 48), 'share_token_created_at' => now()]);
        $department->volunteers()->attach(Volunteer::factory()->for(Congregation::factory())->create(['status' => 'approved']));

        $html = $this->assertStructure(
            $this->get(route('share.show', $department->share_token)),
            "O'Hare Parking – Volunteer status – VS Connect",
            appLayout: false
        );
        // Status groups are real headings in the share page's list view (A-17), under the
        // "Volunteers" h2 (T-095). The status symbol is decorative there, so it isn't read
        // before the name (T-045).
        $this->assertMatchesRegularExpression('/<h2 id="volunteers-heading"[^>]*>Volunteers \(1\)<\/h2>/', $html);
        $this->assertMatchesRegularExpression('/<h3 style="[^"]*"><span aria-hidden="true">[^<]+<\/span> Approved<\/h3>/', $html);

        $department->update(['share_passphrase_hash' => Hash::make('open sesame')]);
        $this->assertStructure($this->get(route('share.show', $department->share_token)), 'Enter passphrase – VS Connect', appLayout: false);
    }

    public function test_every_mapped_title_is_unique_and_every_page_route_is_mapped(): void
    {
        $titles = collect(PageTitle::ROUTES)->keys()->map(fn ($name) => PageTitle::for($name, 'VS Connect'));
        $this->assertSame($titles->count(), $titles->unique()->count(), 'Two routes share a title.');

        // Every named GET route that renders a page (not JSON, images or redirects) has a title.
        $notPages = ['storage.local', 'profile.two-factor.qr-code'];
        $unmapped = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods()) && $route->getName())
            ->map(fn ($route) => $route->getName())
            ->reject(fn ($name) => str_ends_with($name, '.lock.show') || in_array($name, $notPages))
            ->reject(fn ($name) => array_key_exists($name, PageTitle::ROUTES))
            ->values()->all();

        $this->assertSame([], $unmapped);
    }

    public function test_forgot_password_status_is_shown_once(): void
    {
        $html = $this->withSession(['status' => 'If an account exists for that email address, we have sent a password reset link to it.'])
            ->get(route('password.request'))->getContent();

        $this->assertSame(1, substr_count($html, 'If an account exists for that email address'));
    }

    public function test_a_view_title_override_is_escaped_once(): void
    {
        $this->assertSame("O'Hare – VS Connect", PageTitle::for('nope', 'VS Connect', "O'Hare"));
        $this->assertSame('VS Connect', PageTitle::for(null, 'VS Connect'));
    }
}
