<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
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

        // Unknown congregation first, then waiting, denied, approved (the list's order).
        $this->assertSame([
            ['Una Person', 'Unknown', 'Approved', '12/01/2026 9:30am', ''],
            ['Wes Person', 'Ely & <b>North</b>', 'Awaiting Approval', '12/01/2026 9:30am', '<script>alert(1)</script>'],
            ['Dee Person', 'Ely & <b>North</b>', 'Not Approved', '—Not recorded', ''],
            ['Amy Person', 'Ely & <b>North</b>', 'Approved', '12/01/2026 9:30am', 'Has served before.'],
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
        $this->assertSame(4, $xpath->query('//table[@id="volunteers"]//td/span[contains(@class,"rounded-md")]/svg[@aria-hidden="true"]')->length);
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

    public function test_volunteer_rows_match_the_list_order(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely']);
        $volunteers = collect([
            $this->volunteer('A1', 'approved', $ely),
            $this->volunteer('U1', 'approved', null),
            $this->volunteer('W1', 'waiting', $ely),
            $this->volunteer('A2', 'approved', $ely),
            $this->volunteer('U2', 'waiting', null),
            $this->volunteer('D1', 'denied', $ely, 'note'),
        ])->each->load('congregation');

        $generator = app(EmailGenerator::class);
        $rows = $generator->volunteerRows($volunteers);

        $this->assertSame(['U2 Person', 'U1 Person', 'W1 Person', 'D1 Person', 'A1 Person', 'A2 Person'], $rows->pluck('name')->all());
        $this->assertSame([null, null, 'Ely', 'Ely', 'Ely', 'Ely'], $rows->pluck('congregation')->all());
        $this->assertSame([null, null, null, 'note', null, null], $rows->pluck('notes')->all());

        // The same order as the generated list's lines.
        preg_match_all('/<li[^>]*>(\w+ Person)/', $generator->volunteerListHtml($volunteers, withDepartments: false), $m);
        $this->assertSame($rows->pluck('name')->all(), $m[1]);
    }
}
