<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Tailwind Blade components (T-041) and the converted layouts: markup contracts that the
 * JS modules (T-040) and the T-033 accessibility specs rely on. Each component has a usage
 * example here until pages adopt it in phase 4.
 */
class UiComponentsTest extends TestCase
{
    use RefreshDatabase;

    private function render(string $blade, array $errors = []): string
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag($errors));
        view()->share('errors', $bag);

        // Blade::render() of an inline template with named slots leaves one output buffer
        // open (Blade::render quirk; real views don't); close it so PHPUnit stays quiet.
        $level = ob_get_level();
        $html = Blade::render($blade);
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        return $this->squish($html);
    }

    /** Blade leaves runs of spaces where attributes are conditional; compare on single spaces. */
    private function squish(string $html): string
    {
        return preg_replace(['/\s+/', '/ >/'], [' ', '>'], $html);
    }

    public function test_button_defaults_to_type_button_and_renders_links_and_variants(): void
    {
        $html = $this->render('<x-button variant="primary">Save</x-button><x-button href="/x" size="sm">Edit</x-button><x-button type="submit" variant="danger" disabled>Delete</x-button>');

        $this->assertStringContainsString('<button type="button"', $html);
        $this->assertStringContainsString('bg-indigo-600', $html);
        $this->assertMatchesRegularExpression('/<a href="\/x" class="[^"]*min-h-8/', $html);
        $this->assertMatchesRegularExpression('/<button type="submit" class="[^"]*bg-red-600[^"]*" disabled/', $html);
    }

    public function test_icon_button_is_named_by_its_label_and_icon_is_hidden(): void
    {
        $html = $this->render('<x-icon-button icon="delete" label="Delete Smith, John" variant="danger" />');

        $this->assertStringContainsString('aria-label="Delete Smith, John"', $html);
        $this->assertStringContainsString('size-8', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('focusable="false"', $html);
    }

    public function test_input_links_label_help_and_error_with_the_error_first(): void
    {
        $html = $this->render('<x-input name="first_name" label="First name" help="As on the badge." required />', ['first_name' => ['Enter a first name.']]);

        $this->assertStringContainsString('<label for="first_name"', $html);
        $this->assertStringContainsString('aria-describedby="first_name-error first_name-help"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('<p id="first_name-error"', $html);
        $this->assertStringContainsString('Enter a first name.', $html);
        $this->assertStringContainsString('required', $html);
    }

    public function test_input_without_error_or_help_has_no_describedby_and_keeps_extra_ids(): void
    {
        $plain = $this->render('<x-input name="q" label="Search" label-hidden />');
        $this->assertStringNotContainsString('aria-describedby', $plain);
        $this->assertStringNotContainsString('aria-invalid', $plain);
        $this->assertMatchesRegularExpression('/<label for="q" class="[^"]*sr-only/', $plain);

        $extra = $this->render('<x-input name="code" label="Code" aria-describedby="code-hint" />', ['code' => ['Wrong code.']]);
        $this->assertStringContainsString('aria-describedby="code-error code-hint"', $extra);
    }

    public function test_password_inputs_are_never_refilled(): void
    {
        $html = $this->render('<x-input name="password" type="password" label="Password" value="secret" />');

        $this->assertStringNotContainsString('secret', $html);
    }

    public function test_array_names_map_to_error_keys_and_ids(): void
    {
        $html = $this->render('<x-input name="user[email]" label="Email" />', ['user.email' => ['Bad email.']]);

        $this->assertStringContainsString('id="user-email"', $html);
        $this->assertStringContainsString('Bad email.', $html);
    }

    public function test_textarea_select_and_checkbox_are_wired_the_same_way(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-textarea name="notes" label="Notes" help="Shown in lists." />
            <x-select name="status" label="Status"><option value="a">A</option><x-slot:after><x-icon-button icon="add" label="Add a congregation" /></x-slot:after></x-select>
            <x-checkbox name="remember" label="Remember me" />
            <x-checkbox name="departments[]" value="3" id="dept-3" label="Parking" checked />
        BLADE, ['status' => ['Pick a status.'], 'remember' => ['Nope.']]);

        $this->assertStringContainsString('aria-describedby="notes-help"', $html);
        $this->assertMatchesRegularExpression('/<select id="status" name="status"\s+aria-describedby="status-error"\s+aria-invalid="true"/', $html);
        $this->assertStringContainsString('aria-label="Add a congregation"', $html);
        $this->assertStringContainsString('<label for="remember"', $html);
        $this->assertStringContainsString('aria-describedby="remember-error"', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" id="dept-3" name="departments\[\]" value="3" checked/', $html);
    }

    public function test_error_summary_links_each_error_to_its_field(): void
    {
        $this->assertSame('', trim($this->render('<x-error-summary />')));

        $html = $this->render('<x-error-summary :fields="[\'departments\' => \'dept-1\']" />', [
            'first_name' => ['Enter a first name.'],
            'departments.0' => ['Pick a department.'],
        ]);

        // Focused on load (T-076), so a named group rather than role="alert" (read once).
        $this->assertStringNotContainsString('role="alert"', $html);
        $this->assertMatchesRegularExpression('/<div id="error-summary" role="group" aria-labelledby="error-summary-title" aria-describedby="error-summary-list"\s+tabindex="-1" autofocus data-error-summary/', $html);
        $this->assertStringContainsString('<h2 id="error-summary-title"', $html);
        $this->assertStringContainsString('<ul id="error-summary-list" role="list"', $html);
        $this->assertStringContainsString("There's a problem", $html);
        $this->assertStringContainsString('href="#first_name"', $html);
        $this->assertStringContainsString('href="#dept-1"', $html);
        $this->assertStringContainsString('role="list"', $html);
    }

    public function test_alert_roles_and_dismiss_button(): void
    {
        $this->assertStringNotContainsString('role=', $this->render('<x-alert type="warning">Static notice</x-alert>'));
        $this->assertStringContainsString('role="alert"', $this->render('<x-alert type="danger" live>Failed</x-alert>'));

        $html = $this->render('<x-alert type="success" live dismissible title="Saved">Done.</x-alert>');
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('data-dismissible', $html);
        $this->assertMatchesRegularExpression('/<button type="button" aria-label="Close" [^>]*data-dismiss/', $html);
    }

    public function test_card_is_a_labelled_section_with_the_given_heading_level(): void
    {
        $html = $this->render('<x-card title="Two-factor sign-in" :level="3">Body</x-card><x-card>Plain</x-card>');

        $this->assertStringContainsString('<section aria-labelledby="card-two-factor-sign-in-title"', $html);
        $this->assertStringContainsString('<h3 id="card-two-factor-sign-in-title"', $html);
        $this->assertMatchesRegularExpression('/<div\s+class="overflow-hidden[^"]*">\s*<div class="[^"]*">Plain/', $html);
    }

    public function test_table_is_a_scrollable_region_named_by_its_caption(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-table caption="Users">
                <x-slot:head><x-table.th>Name</x-table.th><x-table.th><span class="sr-only">Actions</span></x-table.th></x-slot:head>
                <x-table.row><x-table.th scope="row">Ann</x-table.th><x-table.td actions>…</x-table.td></x-table.row>
            </x-table>
        BLADE);

        $this->assertMatchesRegularExpression('/<div role="region" aria-labelledby="table-users-caption" tabindex="0"\s+class="relative overflow-x-auto/', $html);
        $this->assertStringContainsString('<caption id="table-users-caption" class="sr-only">Users</caption>', $html);
        $this->assertStringContainsString('<th scope="col"', $html);
        $this->assertStringContainsString('<th scope="row"', $html);
    }

    public function test_badge_variants_including_the_status_variants_from_config(): void
    {
        $html = $this->render('<x-badge variant="success" icon="on">On</x-badge><x-badge variant="accent">Admin</x-badge>');

        $this->assertStringContainsString('bg-green-50', $html);
        $this->assertStringContainsString('size-3', $html);
        $this->assertStringContainsString('bg-indigo-50', $html);

        $this->assertStringContainsString('bg-amber-50', Blade::render('<x-badge :variant="$v">W</x-badge>', ['v' => config('ivs.statuses.waiting.badge_variant')]));
    }

    public function test_dropdown_is_a_disclosure_with_pressed_and_current_items(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-dropdown id="theme-menu">
                <x-slot:trigger>Theme<span class="sr-only" data-theme-current>: Auto</span></x-slot:trigger>
                <x-dropdown.item icon="theme-dark" data-theme-value="dark" aria-pressed="false" data-disclosure-close>Dark</x-dropdown.item>
                <x-dropdown.divider />
                <x-dropdown.item href="/profile" current>Profile</x-dropdown.item>
            </x-dropdown>
        BLADE);

        $this->assertMatchesRegularExpression('/<button type="button" id="theme-menu-button" aria-expanded="false" aria-controls="theme-menu" data-disclosure="dropdown"/', $html);
        $this->assertMatchesRegularExpression('/<div id="theme-menu" hidden/', $html);
        $this->assertStringContainsString('data-theme-value="dark"', $html);
        $this->assertStringContainsString('group-aria-pressed:block', $html); // check mark, not colour alone
        $this->assertStringContainsString('role="separator"', $html);
        $this->assertStringContainsString('<a href="/profile" aria-current="page"', $html);
    }

    public function test_modal_is_a_labelled_dialog_with_a_named_close_button(): void
    {
        $html = $this->render('<x-modal id="quick-add" title="Add a congregation">Form<x-slot:footer><x-button>Cancel</x-button></x-slot:footer></x-modal>');

        $this->assertMatchesRegularExpression('/<dialog id="quick-add" aria-labelledby="quick-add-title"/', $html);
        $this->assertStringContainsString('<h2 id="quick-add-title"', $html);
        $this->assertStringNotContainsString('autofocus', $html);
        $this->assertMatchesRegularExpression('/aria-label="Close dialog" [^>]*data-dialog-close/', $html);

        $this->assertStringContainsString('tabindex="-1" autofocus', $this->render('<x-modal id="a" title="About" focus-title>x</x-modal>'));
    }

    public function test_tabs_have_roles_ids_and_roving_tabindex(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-tabs label="Email type">
                <x-tabs.tab id="tab-boe" panel="panel-boe" selected>BOE</x-tabs.tab>
                <x-tabs.tab id="tab-ovs" panel="panel-ovs">Overseers</x-tabs.tab>
            </x-tabs>
            <x-tabs.panel id="panel-boe" tab="tab-boe" selected>A</x-tabs.panel>
            <x-tabs.panel id="panel-ovs" tab="tab-ovs">B</x-tabs.panel>
        BLADE);

        $this->assertStringContainsString('role="tablist" aria-label="Email type" data-tabs', $html);
        $this->assertStringContainsString('role="tab" id="tab-boe" aria-controls="panel-boe" aria-selected="true" tabindex="0"', $html);
        $this->assertStringContainsString('role="tab" id="tab-ovs" aria-controls="panel-ovs" aria-selected="false" tabindex="-1"', $html);
        $this->assertMatchesRegularExpression('/role="tabpanel" id="panel-ovs" aria-labelledby="tab-ovs" tabindex="0"\s+hidden/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="panel-boe"[^>]*hidden/', $html);
    }

    public function test_accordion_items_are_headings_with_expandable_regions(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-accordion>
                <x-accordion.item id="boe-0" :level="3" open><x-slot:title>Unknown <x-badge variant="warning">Assign congregations (2)</x-badge></x-slot:title>A</x-accordion.item>
                <x-accordion.item id="boe-1"><x-slot:title>Ely</x-slot:title>B</x-accordion.item>
            </x-accordion>
        BLADE);

        $this->assertStringContainsString('data-accordion', $html);
        $this->assertMatchesRegularExpression('/<h3 class="m-0">\s*<button type="button" id="boe-0-button" aria-expanded="true" aria-controls="boe-0" data-disclosure="accordion"/', $html);
        $this->assertStringContainsString('aria-expanded="false" aria-controls="boe-1"', $html);
        $this->assertMatchesRegularExpression('/id="boe-1" role="region" aria-labelledby="boe-1-button" data-state="closed"\s+hidden/', $html);
        $this->assertStringContainsString('motion-reduce:transition-none', $html);
    }

    public function test_copy_field_has_a_label_and_a_named_copy_button(): void
    {
        $html = $this->render('<x-copy-field label="Subject" value="Hello &amp; welcome" />');

        $this->assertStringContainsString('<label for="copy-subject"', $html);
        $this->assertStringContainsString('readonly', $html);
        $this->assertStringContainsString('aria-label="Copy subject"', $html);
        $this->assertStringContainsString('data-copy-text="Hello &amp;amp; welcome"', $html);
        $this->assertStringContainsString('group-data-[state=copied]:block', $html);
    }

    public function test_app_layout_nav_menus_and_about_dialog(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Ada Admin']);

        $html = $this->actingAs($admin)->get(route('volunteers.index'))->assertOk()->getContent();
        $html = $this->squish($html);

        $this->assertStringContainsString('<nav aria-label="Main"', $html);
        $this->assertMatchesRegularExpression('/aria-controls="main-nav" aria-expanded="false" data-disclosure="nav"/', $html);
        // Closed panel is display:none below lg (CSS), so its links leave the Tab order.
        $this->assertMatchesRegularExpression('/<div id="main-nav" data-state="closed"\s+class="hidden max-lg:data-\[state=open\]:block/', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*\/volunteers"[^>]*aria-current="page">Volunteers</', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString('>Users</a>', $html);
        $this->assertStringContainsString('aria-controls="theme-menu"', $html);
        $this->assertStringContainsString('data-theme-current', $html);
        $this->assertSame(3, substr_count($html, ' data-disclosure-close='));
        $this->assertStringContainsString('aria-controls="user-menu"', $html);
        $this->assertStringContainsString('Ada Admin', $html);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="logout-form"/', $html);
        $this->assertStringContainsString('data-dialog-open="modal-about" aria-haspopup="dialog"', $html);
        $this->assertStringContainsString('<dialog id="modal-about" aria-labelledby="modal-about-title"', $html);
        $this->assertStringNotContainsString('data-bs-', substr($html, strpos($html, '<body'), strpos($html, '<main') - strpos($html, '<body')));
    }

    public function test_about_dialog_describes_the_app_and_ends_with_the_licence_and_icon_credit(): void
    {
        $html = $this->squish($this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent());
        $start = strpos($html, '<dialog id="modal-about"');
        $this->assertNotFalse($start);
        $about = substr($html, $start, strpos($html, '</dialog>', $start) - $start);

        // T-055: plain description, with no claim that the app sends email itself.
        $this->assertStringContainsString('body of elders', $about);
        $this->assertStringContainsString('read-only link', $about);
        $this->assertStringContainsString('<p>You can:</p> <ul', $about);
        $this->assertStringContainsString('where each one stands', $about);
        $this->assertStringNotContainsString('approval status', $about); // not true for "More information needed"
        $this->assertStringContainsString("The emails aren't sent from here", $about);

        // This app's licence, then the Font Awesome credit (CC BY 4.0) as the last line.
        $licence = strpos($about, '© 2025 Jason Raveling. ');
        $this->assertNotFalse($licence);
        $this->assertMatchesRegularExpression('/Icons by <a href="https:\/\/fontawesome\.com" class="[^"]*underline[^"]*">Font Awesome Free<\/a>, licensed under <a href="https:\/\/creativecommons\.org\/licenses\/by\/4\.0\/" class="[^"]*underline[^"]*">CC BY 4\.0<\/a>\.<\/p>/', $about);
        $this->assertStringNotContainsString('<p', substr($about, strpos($about, 'Icons by')), 'The Font Awesome credit is the last line.');
        $this->assertLessThan(strpos($about, 'Icons by'), $licence);
        // Same-tab links, and no contact details.
        $this->assertStringNotContainsString('target=', $about);
        $this->assertStringNotContainsString('jasonrav', $about);
    }

    /** The About dialog's slice of the dashboard page, whitespace squished. */
    private function aboutDialog(): string
    {
        $html = $this->squish($this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent());
        $start = strpos($html, '<dialog id="modal-about"');

        return substr($html, $start, strpos($html, '</dialog>', $start) - $start);
    }

    public function test_about_dialog_links_the_licence_and_source_code_from_config(): void
    {
        // T-056: the default is the upstream repo; a fork can override it.
        $this->assertSame('https://github.com/JasonRaveling/volunteer-services-connect', config('ivs.repository_url'));
        $about = $this->aboutDialog();

        $this->assertMatchesRegularExpression(
            // T-068 wording; no space before the comma or the full stop.
            '/<p>© 2025 Jason Raveling\. <a href="https:\/\/github\.com\/JasonRaveling\/volunteer-services-connect" class="[^"]*underline[^"]*">Source code<\/a> on GitHub, released under the <a href="https:\/\/github\.com\/JasonRaveling\/volunteer-services-connect\/blob\/main\/LICENSE" class="[^"]*underline[^"]*">MIT License<\/a>\.<\/p>/',
            $about,
        );
        // Order: description, licence line, Font Awesome credit last.
        $this->assertLessThan(strpos($about, 'MIT License'), strpos($about, "The emails aren't sent from here"));
        $this->assertLessThan(strpos($about, 'Icons by'), strpos($about, 'Source code</a>'));
    }

    public function test_about_dialog_uses_a_forks_repository_and_hides_the_links_when_it_is_empty(): void
    {
        config(['ivs.repository_url' => 'https://example.org/fork']);
        $about = $this->aboutDialog();
        $this->assertStringContainsString('href="https://example.org/fork/blob/main/LICENSE"', $about);
        $this->assertStringContainsString('href="https://example.org/fork"', $about);

        config(['ivs.repository_url' => '']);
        $about = $this->aboutDialog();
        $this->assertStringContainsString('<p>© 2025 Jason Raveling. Released under the MIT License.</p>', $about);
        $this->assertStringNotContainsString('Source code', $about);
        $this->assertStringNotContainsString('on GitHub', $about);
        $this->assertStringNotContainsString('/blob/main/LICENSE', $about);
        $this->assertStringContainsString('Font Awesome Free</a>', $about); // the credit always stays
    }

    public function test_logo_is_text_with_decorative_svgs_and_no_inline_styles(): void
    {
        // T-066: logo C2. The tool name is real text (the link's name); mark and dots are aria-hidden.
        $html = $this->squish($this->render('<x-logo name="VS Connect" href="/" />'));

        $this->assertMatchesRegularExpression('#^<a href="/" class="inline-grid [^"]*">#', $html);
        $this->assertMatchesRegularExpression('#<span class="[^"]*font-extrabold[^"]*">VS Connect</span>#', $html);
        $this->assertSame(5, substr_count($html, '<svg '));
        $this->assertSame(1, substr_count($html, '<svg class="row-span-2 block size-[1.8em] shrink-0" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'));
        $this->assertSame(4, substr_count($html, 'viewBox="0 0 2 2"'));
        $this->assertStringContainsString('aria-hidden="true"> <svg class="block size-[0.2em]', $html); // dots' wrapper
        // Accessible name = text only: no title/aria-label/role=img in the logo.
        foreach (['<title', 'aria-label', 'role="img"', ' style='] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
        // Cut-outs are masks with ids that the shapes use.
        preg_match_all('#<mask id="(logo(?:-\d+)?-(?:badge|check))"#', $html, $m);
        $this->assertCount(2, $m[1]);
        foreach ($m[1] as $id) {
            $this->assertStringContainsString('mask="url(#'.$id.')"', $html);
        }
        // Forced colours: every shape follows the text colour (link or plain span).
        $this->assertSame(6, substr_count($html, 'forced-colors:fill-current'));
        $this->assertStringNotContainsString('LinkText', $html);

        // Without href it's a plain span (the set-up-only header).
        $this->assertMatchesRegularExpression('#^<span class="inline-grid#', $this->squish($this->render('<x-logo name="VS Connect" />')));
    }

    public function test_logo_mask_ids_are_stable_across_requests_and_unique_within_one(): void
    {
        // T-066 review: no random ids, so the page HTML is the same on every request.
        $user = User::factory()->create();
        $first = $this->actingAs($user)->get(route('dashboard'))->getContent();
        $second = $this->actingAs($user)->get(route('dashboard'))->getContent();
        foreach ([$first, $second] as $html) {
            $this->assertStringContainsString('<mask id="logo-badge"', $html);
            $this->assertStringContainsString('<mask id="logo-check"', $html);
        }

        // Two logos in one render get different ids.
        request()->attributes->remove('logoCount');
        $two = $this->render('<x-logo name="A" /><x-logo name="B" />');
        $this->assertStringContainsString('<mask id="logo-badge"', $two);
        $this->assertStringContainsString('<mask id="logo-2-badge"', $two);
        $this->assertStringContainsString('mask="url(#logo-2-check)"', $two);
    }

    public function test_header_brand_link_is_the_logo_named_by_the_tool_name(): void
    {
        $html = $this->squish($this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent());
        $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));

        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(url('/'), '#').'" class="inline-grid[^"]*">\s*<svg[^>]*aria-hidden="true"#', $header);
        $this->assertStringContainsString('>'.config('ivs.tool_name').'</span>', $header);
    }

    public function test_theme_menu_is_an_icon_button_left_of_about(): void
    {
        $html = $this->squish($this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent());

        // T-051: the theme button comes before About in the header's utility list.
        $theme = strpos($html, 'id="theme-menu-button"');
        $this->assertNotFalse($theme);
        $this->assertLessThan(strpos($html, 'data-dialog-open="modal-about"'), $theme);

        $button = substr($html, $theme, strpos($html, '</button>', $theme) - $theme);
        // Icon-only, no caret, 36px target, a border in forced colours.
        $this->assertStringContainsString('size-9', $button);
        $this->assertStringContainsString('forced-colors:border-[CanvasText]', $button);
        $this->assertStringNotContainsString('icon-caret', $button);
        foreach (['light' => 'sun', 'dark' => 'moon', 'auto' => 'computer-desktop'] as $choice => $_) {
            $this->assertMatchesRegularExpression('/<svg class="[^"]*icon-theme-'.$choice.'[^"]*in-data-\\[theme-choice=/', $button);
            $this->assertStringContainsString('data-theme-icon="'.$choice.'"', $button);
        }
        // The name is real text (not only a title), and states the choice.
        $this->assertMatchesRegularExpression('/<span class="sr-only" data-theme-current>Theme: Auto<\/span>/', $button);
        $this->assertStringNotContainsString(' title=', $button);
        $this->assertStringNotContainsString('aria-label=', $button);

        // The pre-paint script records the choice so the icon is right before first paint.
        $this->assertStringContainsString("setAttribute('data-theme-choice', t)", $html);
    }

    public function test_staff_do_not_see_admin_links_and_flash_messages_are_live_and_dismissible(): void
    {
        $staff = User::factory()->create(['is_admin' => false]);

        $html = $this->actingAs($staff)->withSession(['status' => 'Saved.', 'error' => 'Oops.'])->get(route('dashboard'))->assertOk()->getContent();
        $html = $this->squish($html);

        $this->assertStringNotContainsString('>Users</a>', $html);
        $this->assertMatchesRegularExpression('/<div role="status" data-dismissible[^>]*>.*Saved\./s', $html);
        $this->assertMatchesRegularExpression('/<div role="alert" data-dismissible[^>]*>.*Oops\./s', $html);
    }

    public function test_guest_layout_shows_login_link(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/href="[^"]*\/login">Log in<\/a>/', $html);
        $this->assertStringNotContainsString('aria-controls="user-menu"', $html);
    }
}
