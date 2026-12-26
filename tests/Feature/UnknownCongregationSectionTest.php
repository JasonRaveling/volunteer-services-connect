<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-052: volunteers with no congregation get their own "More information needed" section in {{ volunteer_list }}. */
class UnknownCongregationSectionTest extends TestCase
{
    use RefreshDatabase;

    private const HEADING = 'More information needed';

    /** U+26A0 WARNING SIGN + U+FE0E (text presentation, not the emoji). */
    private const ICON = "\u{26A0}\u{FE0E}";

    private function paragraph(): string
    {
        return config('ivs.unknown_congregation_section.paragraph');
    }

    private function known(array $attributes = []): Volunteer
    {
        return Volunteer::factory()->for(Congregation::factory())->create($attributes)->load('departments');
    }

    private function unknown(array $attributes = []): Volunteer
    {
        return Volunteer::factory()->create(['congregation_id' => null] + $attributes)->load('departments');
    }

    public function test_the_wording_lives_in_config_with_the_default_text(): void
    {
        $this->assertSame(self::HEADING, config('ivs.unknown_congregation_section.heading'));
        $this->assertSame("We are unable to request approval for one or more volunteers because we don't know which congregation they attend. Please ask them which congregation they attend and let us know.", $this->paragraph());

        config(['ivs.unknown_congregation_section.paragraph' => 'Changed wording.']);
        $html = (new EmailGenerator)->volunteerListHtml(collect([$this->unknown()]));
        $this->assertStringContainsString('>Changed wording.</p>', $html);
    }

    public function test_with_waiting_volunteers_the_section_sits_above_awaiting_approval(): void
    {
        $html = (new EmailGenerator)->volunteerListHtml(collect([$this->known(['status' => 'waiting']), $this->unknown()]));

        $this->assertLessThan(strpos($html, '◴ Awaiting Approval'), strpos($html, self::HEADING));
        $this->assertLessThan(strpos($html, '◴ Awaiting Approval'), strpos($html, e($this->paragraph())));
    }

    public function test_the_section_colour_and_icon_live_in_config_and_pass_aa(): void
    {
        $this->assertSame('#8a6100', config('ivs.unknown_congregation_section.color_email'));
        $this->assertSame(self::ICON, config('ivs.unknown_congregation_section.icon'));

        // WCAG contrast of the amber on a white email background: ≥ 4.5:1 for normal text.
        $luminance = function (string $hex): float {
            $channels = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
            [$r, $g, $b] = array_map(fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $channels);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        $this->assertGreaterThanOrEqual(4.5, 1.05 / ($luminance(config('ivs.unknown_congregation_section.color_email')) + 0.05));

        config(['ivs.unknown_congregation_section.color_email' => '#123456']);
        $html = (new EmailGenerator)->volunteerListHtml(collect([$this->unknown()]));
        $this->assertSame(2, substr_count($html, 'color:#123456;')); // heading + line; the paragraph is unstyled
        $this->assertStringContainsString('<p>'.e($this->paragraph()).'</p>', $html);
        $this->assertStringNotContainsString('aria-hidden', $html); // plain symbol in emails
    }

    public function test_no_unknown_volunteers_means_no_section(): void
    {
        $html = (new EmailGenerator)->volunteerListHtml(collect([$this->known(['status' => 'approved']), $this->known(['status' => 'waiting'])]));

        $this->assertStringNotContainsString(self::HEADING, $html);
        $this->assertStringNotContainsString($this->paragraph(), $html);
        $this->assertStringStartsWith('<p style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:#373737;">◴ Awaiting Approval</p><ul style="margin:0;">', $html);
        $this->assertSame(2, substr_count($html, '<ul'));
    }

    public function test_unknown_volunteers_move_into_the_section_before_the_status_groups(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $amy = $this->known(['first_name' => 'Amy', 'last_name' => 'Known', 'status' => 'approved']);
        $sam = $this->unknown(['first_name' => 'Sam', 'last_name' => 'Unknown', 'status' => 'approved', 'notes_public' => 'Evenings']);
        $sam->departments()->attach($department);
        $sam->load('departments');

        $html = (new EmailGenerator)->volunteerListHtml(collect([$amy, $sam]));

        // Sam is only in the new section, never under "Approved".
        $this->assertSame(1, substr_count($html, 'Sam Unknown'));
        $approved = substr($html, strpos($html, '✓ Approved'));
        $this->assertStringContainsString('Amy Known', $approved);
        $this->assertStringNotContainsString('Sam Unknown', $approved);

        // The section comes first, above the status groups.
        $this->assertStringStartsWith(
            '<p style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:#8a6100;">'.self::ICON.' More information needed</p>'
            .'<p>'.e($this->paragraph()).'</p>' // unstyled: the email's normal text colour
            .'<ul style="margin:0;"><li style="color:#8a6100;">Sam Unknown (Parking) — Evenings'
            .' <small style="color:#666;">(updated '.$sam->status_updated_at->timezone(config('ivs.default_settings.timezone'))->format('m/d/Y').')</small></li></ul>' // date only (T-098)
            .'<p style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:#006b00;">✓ Approved</p>',
            $html
        );
    }

    public function test_all_unknown_shows_only_the_section_alphabetically(): void
    {
        $html = (new EmailGenerator)->volunteerListHtml(collect([
            $this->unknown(['first_name' => 'Ann', 'last_name' => 'A', 'status' => 'approved']),
            $this->unknown(['first_name' => 'Wes', 'last_name' => 'W', 'status' => 'waiting']),
        ]));

        $this->assertStringStartsWith('<p style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:#8a6100;">'.self::ICON.' More information needed</p>', $html);
        foreach (config('ivs.statuses') as $status) {
            $this->assertStringNotContainsString($status['nicename'], $html);
        }
        // Alphabetical by last name since T-097 (it was status order).
        $this->assertLessThan(strpos($html, 'Wes W'), strpos($html, 'Ann A'));
    }

    public function test_names_and_notes_are_escaped(): void
    {
        $html = (new EmailGenerator)->volunteerListHtml(collect([
            $this->unknown(['first_name' => '<b>Bo</b>', 'last_name' => "O'Hara", 'notes_public' => '<script>x</script>']),
        ]));

        $this->assertStringContainsString('&lt;b&gt;Bo&lt;/b&gt; O&#039;Hara', $html);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<b>Bo', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_department_email_on_the_dashboard_has_the_section_and_boe_emails_do_not(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $known = Volunteer::factory()->for(Congregation::factory()->create(['name' => 'Ely']))->create(['first_name' => 'Kay', 'last_name' => 'Known']);
        $unknown = Volunteer::factory()->create(['first_name' => 'Una', 'last_name' => 'Known', 'congregation_id' => null]);
        $known->departments()->attach($department);
        $unknown->departments()->attach($department);

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $bodies = [];
        preg_match_all('/<div class="email-text[^"]*"[^>]*>(.*?)<\/div>\s*<\/div>/s', $html, $bodies);
        $this->assertCount(2, $bodies[1]); // Ely (BOE) + Parking (department); the unknown group has no email
        [$boe, $overseer] = $bodies[1];
        $this->assertStringNotContainsString(self::HEADING, $boe);
        $this->assertStringNotContainsString('Una Known', $boe);
        $this->assertStringContainsString(self::HEADING, $overseer);
        $this->assertGreaterThan(strpos($overseer, self::HEADING), strpos($overseer, 'Una Known (Parking)'));
    }

    public function test_share_page_section_is_a_peer_heading_without_departments(): void
    {
        $department = Department::factory()->create(['name' => 'Parking', 'share_token' => str_repeat('d', 48), 'share_token_created_at' => now()]);
        $department->volunteers()->attach(Volunteer::factory()->for(Congregation::factory())->create(['first_name' => 'Kay', 'last_name' => 'Known', 'status' => 'approved']));
        $department->volunteers()->attach(Volunteer::factory()->create(['first_name' => 'Una', 'last_name' => 'Known', 'congregation_id' => null]));

        $html = $this->get(route('share.show', $department->share_token))->assertOk()->getContent();

        // Outline: h1 department → h2 "Volunteers" (T-095) → h3 "More information needed" →
        // h3 status groups (no skipped levels), in the list view.
        preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/s', $html, $headings, PREG_SET_ORDER);
        $outline = array_map(fn ($h) => $h[1].':'.trim(strip_tags($h[2])), $headings);
        $this->assertSame(['1:Parking volunteer status', '2:Volunteers (2)', '3:'.self::ICON.' More information needed', '3:✓ Approved'], $outline);
        // The warning symbol is hidden from screen readers there, like the status symbols.
        $this->assertStringContainsString('color:#8a6100;"><span aria-hidden="true">'.self::ICON.'</span> More information needed</h3>', $html);
        $this->assertStringContainsString('<li style="color:#8a6100;">Una Known <small', $html); // no department names
    }
}
