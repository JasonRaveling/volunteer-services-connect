<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The share page's volunteer table, list/table toggle and logo (T-095). */
class ShareVolunteerTableTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'table-token-0123456789';

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::factory()->create(['name' => 'Parking', 'share_token' => self::TOKEN, 'share_token_created_at' => now()]);
    }

    /** Attach a volunteer to the department; null $updated clears the stamped date. */
    private function volunteer(string $first, string $status, ?Congregation $congregation, ?string $notes = null, ?string $updated = '2026-12-01 15:30:00'): Volunteer
    {
        $volunteer = Volunteer::factory()->create([
            'first_name' => $first, 'last_name' => 'Person', 'status' => $status,
            'congregation_id' => $congregation?->id, 'notes_public' => $notes, 'notes_internal' => 'INTERNAL ONLY',
        ]);
        // The model stamps the date on save; set the exact value (or none) without events.
        Volunteer::whereKey($volunteer->id)->update(['status_updated_at' => $updated]);
        $this->department->volunteers()->attach($volunteer);

        return $volunteer;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    private function text(?DOMElement $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $node?->textContent));
    }

    public function test_table_has_five_columns_rows_in_list_order_and_escaped_values(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely & <b>North</b>']);
        $otherDepartment = Department::factory()->create(['name' => 'SECRET Other Dept']);

        $approved = $this->volunteer('Amy', 'approved', $ely, 'Has served before.');
        $approved->departments()->attach($otherDepartment);
        $this->volunteer('Wes', 'waiting', $ely, '<script>alert(1)</script>');
        $this->volunteer('Dee', 'denied', $ely, null, null);
        $this->volunteer('Una', 'approved', null);

        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame('Volunteers (4)', $this->text($xpath->query('//h2[@id="volunteers-heading"]')->item(0)));

        $table = $xpath->query('//table[@id="volunteers"]')->item(0);
        $this->assertNotNull($table);
        $caption = $xpath->query('caption', $table)->item(0);
        $this->assertSame('Volunteers', $this->text($caption));
        $this->assertStringContainsString('sr-only', $caption->getAttribute('class'));
        // The scroll region is named by the caption and keyboard-focusable.
        $region = $table->parentNode;
        $this->assertSame('region', $region->getAttribute('role'));
        $this->assertSame('0', $region->getAttribute('tabindex'));
        $this->assertSame('volunteers-caption', $region->getAttribute('aria-labelledby'));

        $heads = array_map(fn ($th) => $this->text($th), iterator_to_array($xpath->query('thead//th[@scope="col"]', $table)));
        $this->assertSame(['Name', 'Congregation', 'Status', 'Status Updated', 'Notes'], $heads);

        $rows = [];
        foreach ($xpath->query('tbody/tr', $table) as $tr) {
            $this->assertSame(1, $xpath->query('th[@scope="row"]', $tr)->length);
            $rows[] = array_map(fn ($cell) => $this->text($cell), iterator_to_array($xpath->query('th|td', $tr)));
        }

        // Alphabetical (T-097): last names are all "Person", so first names decide. Una (no
        // congregation) is in the unknown table instead (T-099).
        $this->assertSame([
            ['Amy Person', 'Ely & <b>North</b>', 'Approved', '12/01/2026', 'Has served before.'],
            ['Dee Person', 'Ely & <b>North</b>', 'Not Approved', '—Not recorded', ''],
            ['Wes Person', 'Ely & <b>North</b>', 'Awaiting Approval', '12/01/2026', '<script>alert(1)</script>'],
        ], $rows);

        // Escaped in the HTML, never raw; no other departments (D-003), no internal notes.
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('Ely &amp; &lt;b&gt;North&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('SECRET Other Dept', $html);
        $this->assertStringNotContainsString('INTERNAL ONLY', $html);

        // The em dash is decorative; "Not recorded" is for screen readers.
        $this->assertStringContainsString('<span aria-hidden="true">—</span><span class="sr-only">Not recorded</span>', $html);
        // Status badges carry the word and a decorative icon (not colour alone).
        $this->assertSame(4, $xpath->query('//table//td/span[contains(@class,"rounded-md")]/svg[@aria-hidden="true"]')->length);
        // The unknown-congregation notice sits above the table, in the table panel.
        $panel = $xpath->query('//*[@data-share-view-panel="table"]')->item(0);
        $this->assertStringContainsString('More information needed', $this->text($panel->firstElementChild));
    }

    public function test_list_view_and_toggle_are_hidden_in_the_server_html(): void
    {
        $this->volunteer('Kay', 'approved', Congregation::factory()->create());

        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $table = $xpath->query('//*[@data-share-view-panel="table"]')->item(0);
        $list = $xpath->query('//*[@data-share-view-panel="list"]')->item(0);
        $toggle = $xpath->query('//*[@data-share-view-toggle]')->item(0);
        $this->assertFalse($table->hasAttribute('hidden'));
        $this->assertTrue($list->hasAttribute('hidden'));
        $this->assertTrue($toggle->hasAttribute('hidden'));
        // No "More information needed" notice when every congregation is known.
        $this->assertStringNotContainsString('More information needed', $html);

        // The list is the existing generated list, with h3 status headings under the h2.
        $this->assertStringContainsString('email-text', $list->getAttribute('class'));
        $this->assertSame(1, $xpath->query('h3', $list)->length);
        $this->assertSame(0, $xpath->query('.//h2', $list)->length);

        // The toggle: a named group of two buttons with aria-pressed, table first and pressed.
        $this->assertSame('group', $toggle->getAttribute('role'));
        $this->assertSame('Volunteer list format', $toggle->getAttribute('aria-label'));
        $buttons = iterator_to_array($xpath->query('button', $toggle));
        $this->assertSame(['Show as a table', 'Show as a list'], array_map(fn ($b) => $b->getAttribute('aria-label'), $buttons));
        $this->assertSame(['true', 'false'], array_map(fn ($b) => $b->getAttribute('aria-pressed'), $buttons));
        $this->assertSame(['button', 'button'], array_map(fn ($b) => $b->getAttribute('type'), $buttons));

        // Its script is loaded as a module (Vite), with the CSP nonce.
        $this->assertMatchesRegularExpression('/<script type="module" src="[^"]*share-view[^"]*\.js" nonce="[^"]+"/', $html);
    }

    public function test_locked_link_shows_the_table_after_unlocking(): void
    {
        $this->department->update(['share_passphrase_hash' => Hash::make('open sesame')]);
        $this->volunteer('Hidden', 'waiting', Congregation::factory()->create());

        $this->get(route('share.show', self::TOKEN))->assertOk()->assertDontSee('Hidden Person')->assertDontSee('<table', false);

        $this->post(route('share.unlock', self::TOKEN), ['passphrase' => 'open sesame'])->assertRedirect();

        $this->get(route('share.show', self::TOKEN))->assertOk()
            ->assertSee('<table id="volunteers"', false)
            ->assertSee('<th scope="row"', false)
            ->assertSee('Hidden Person');
    }

    public function test_empty_department_keeps_the_empty_state_without_toggle_or_table(): void
    {
        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();

        $this->assertStringContainsString('No volunteers are currently listed for this department.', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('data-share-view-toggle', $html);
        $this->assertStringNotContainsString('<h2', $html);
    }

    public function test_every_share_page_shows_the_logo_as_plain_text_not_a_link(): void
    {
        $open = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();

        $this->department->update(['share_passphrase_hash' => Hash::make('open sesame')]);
        $unlock = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();

        $this->travelTo('2026-12-10 12:00:00');
        $this->department->update(['share_expires_on' => '2026-12-01']);
        $expired = $this->get(route('share.show', self::TOKEN))->assertStatus(410)->getContent();
        $this->travelBack();

        foreach (['open' => $open, 'unlock' => $unlock, 'expired' => $expired] as $page => $html) {
            $xpath = $this->xpath($html);
            $header = $xpath->query('//header')->item(0);
            $logo = $header->firstElementChild;
            $this->assertSame('span', $logo->nodeName, $page);
            $this->assertSame(0, $xpath->query('.//a', $header)->length, $page);
            // Real text is the name; the mark and dots are hidden from screen readers.
            $this->assertSame('VS Connect', $this->text($logo), $page);
            $this->assertSame(0, $xpath->query('.//svg[not(@aria-hidden="true")][not(ancestor::*[@aria-hidden="true"])]', $logo)->length, $page);
        }
    }

    public function test_table_is_alphabetical_and_the_list_is_alphabetical_within_groups(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely']);
        // Names chosen so case, accents, particles and punctuation matter (T-097).
        $this->volunteer('Zoe', 'approved', $ely)->update(['last_name' => 'Zhang']);
        $this->volunteer('Ana', 'approved', $ely)->update(['last_name' => 'de la Cruz']);
        $this->volunteer('Bea', 'waiting', $ely)->update(['last_name' => 'Ávila']);
        $this->volunteer('Cal', 'approved', null)->update(['last_name' => "O'Brien"]);
        $this->volunteer('Abe', 'waiting', null)->update(['last_name' => 'adams']);
        $this->volunteer('Dan', 'approved', $ely)->update(['last_name' => 'Baker']);

        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $names = fn (string $id) => array_map(fn ($th) => $this->text($th), iterator_to_array($xpath->query('//table[@id="'.$id.'"]/tbody//th[@scope="row"]')));
        $this->assertSame(['Abe adams', "Cal O'Brien"], $names('volunteers-unknown'));
        $this->assertSame(['Bea Ávila', 'Dan Baker', 'Ana de la Cruz', 'Zoe Zhang'], $names('volunteers'));

        // List view: groups kept (unknown first, then status order), alphabetical inside each.
        $list = $xpath->query('//*[@data-share-view-panel="list"]')->item(0);
        $groups = [];
        foreach ($xpath->query('h3', $list) as $heading) {
            $items = $xpath->query('following-sibling::ul[1]/li', $heading);
            $groups[] = array_map(fn ($li) => preg_replace('/ \(updated.*$/', '', $this->text($li)), iterator_to_array($items));
        }
        $this->assertSame([
            ['Abe adams', "Cal O'Brien"],             // More information needed
            ['Bea Ávila'],                            // Awaiting Approval
            ['Dan Baker', 'Ana de la Cruz', 'Zoe Zhang'], // Approved
        ], $groups);
    }

    public function test_status_updated_is_the_local_date_only_in_the_date_format(): void
    {
        // 03:30 UTC on Dec 2 is still Dec 1 in Chicago (the default timezone): the local date shows.
        $this->volunteer('Late', 'approved', Congregation::factory()->create(), null, '2026-12-02 03:30:00');

        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $this->assertStringContainsString('<time datetime="2026-12-01">12/01/2026</time>', $html);
        $this->assertStringNotContainsString('9:30pm', $html);
        // The list view (and the emails) show the date only too (T-098, widened).
        $this->assertStringContainsString('(updated 12/01/2026)', $html);

        // Another date format, with its time part dropped; another timezone.
        Setting::set('time_format', 'j M Y H:i');
        Setting::set('timezone', 'Europe/Berlin');
        $this->get(route('share.show', self::TOKEN))->assertOk()
            ->assertSee('<time datetime="2026-12-02">2 Dec 2026</time>', false);
    }

    public function test_date_only_format_drops_the_time_from_every_offered_format(): void
    {
        foreach (Setting::timeFormats() as $format) {
            Setting::set('time_format', $format);
            $date = Setting::dateOnlyFormat();
            $this->assertDoesNotMatchRegularExpression('/[gGhHisaA]/', $date, $format);
            $this->assertStringStartsWith($date, $format);
        }
    }

    public function test_emails_page_and_volunteers_page_show_the_date_only_and_activity_keeps_the_time(): void
    {
        $volunteer = $this->volunteer('Late', 'approved', Congregation::factory()->create(), null, '2026-12-02 03:30:00');
        $admin = User::factory()->create(['is_admin' => true]);

        // The generated emails on the Emails page (BOE and department).
        $emails = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($emails, '(updated 12/01/2026)'));
        $this->assertStringNotContainsString('9:30pm', $emails);

        // The Volunteers page's "Status updated" column.
        $this->actingAs($admin)->get(route('volunteers.index'))->assertOk()
            ->assertSee('<time datetime="2026-12-01">12/01/2026</time>', false)
            ->assertDontSee('9:30pm');

        // The activity log is the one place that keeps the time (the human, 2026-12-26).
        $this->travelTo('2026-12-02 03:30:00');
        $volunteer->update(['status' => 'denied']);
        $this->actingAs($admin)->get(route('activity.index'))->assertOk()->assertSee('12/01/2026 9:30pm');
    }

    public function test_unknown_congregation_volunteers_get_their_own_table_under_the_alert(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely']);
        $this->volunteer('Kay', 'approved', $ely);
        $this->volunteer('Una', 'waiting', null, 'Ask at the desk');
        $this->volunteer('Ben', 'approved', null, null, null);

        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        // The count is everyone.
        $this->assertSame('Volunteers (3)', $this->text($xpath->query('//h2[@id="volunteers-heading"]')->item(0)));

        // Order in the table panel: alert, unknown table, main table.
        $panel = $xpath->query('//*[@data-share-view-panel="table"]')->item(0);
        $tables = iterator_to_array($xpath->query('.//table', $panel));
        $this->assertSame(['volunteers-unknown', 'volunteers'], array_map(fn ($t) => $t->getAttribute('id'), $tables));
        $alert = $xpath->query('.//*[contains(@class,"bg-amber-50") and contains(@class,"p-4")]', $panel)->item(0);
        $this->assertStringStartsWith('More information needed', $this->text($alert));
        $this->assertSame(1, $xpath->query('following::table[@id="volunteers-unknown"]', $alert)->length);

        // Distinct names: each table's region is labelled by its own caption.
        $unknown = $tables[0];
        $this->assertSame('More information needed', $this->text($xpath->query('caption', $unknown)->item(0)));
        $this->assertSame('volunteers-unknown-caption', $unknown->parentNode->getAttribute('aria-labelledby'));
        $this->assertSame('0', $unknown->parentNode->getAttribute('tabindex'));
        $this->assertSame('Volunteers', $this->text($xpath->query('caption', $tables[1])->item(0)));

        // The same five columns (the human kept Congregation), "Unknown" on every row.
        $heads = array_map(fn ($th) => $this->text($th), iterator_to_array($xpath->query('thead//th[@scope="col"]', $unknown)));
        $this->assertSame(['Name', 'Congregation', 'Status', 'Status Updated', 'Notes'], $heads);
        $rows = [];
        foreach ($xpath->query('tbody/tr', $unknown) as $tr) {
            $rows[] = array_map(fn ($cell) => $this->text($cell), iterator_to_array($xpath->query('th|td', $tr)));
        }
        $this->assertSame([
            ['Ben Person', 'Unknown', 'Approved', '—Not recorded', ''],
            ['Una Person', 'Unknown', 'Awaiting Approval', '12/01/2026', 'Ask at the desk'],
        ], $rows);

        // The main table has only the others.
        $main = array_map(fn ($th) => $this->text($th), iterator_to_array($xpath->query('tbody//th[@scope="row"]', $tables[1])));
        $this->assertSame(['Kay Person'], $main);
        $this->assertSame(0, $xpath->query('.//span[normalize-space()="Unknown"]', $tables[1])->length);
    }

    public function test_no_unknowns_means_no_alert_or_extra_table_and_all_unknown_means_no_main_table(): void
    {
        $this->volunteer('Kay', 'approved', Congregation::factory()->create());
        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $this->assertStringNotContainsString('volunteers-unknown', $html);
        $this->assertStringNotContainsString('More information needed', $html);
        $this->assertSame(1, substr_count($html, '<table'));

        Volunteer::query()->update(['congregation_id' => null]);
        $html = $this->get(route('share.show', self::TOKEN))->assertOk()->getContent();
        $this->assertStringContainsString('<table id="volunteers-unknown"', $html);
        $this->assertStringNotContainsString('<table id="volunteers"', $html);
        $this->assertSame(1, substr_count($html, '<table'));
    }
}
