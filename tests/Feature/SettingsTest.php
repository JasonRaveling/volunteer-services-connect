<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_non_admins_cannot_access_settings(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get(route('settings.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('settings.update'))->assertForbidden();
    }

    public function test_admin_can_view_the_settings_page(): void
    {
        $this->actingAs($this->admin())->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('America/Chicago'); // a timezone option is rendered
    }

    public function test_there_is_no_tool_name_field_and_timezone_is_the_first_field(): void
    {
        // T-062: the name is hard-coded ("VS Connect"), not a setting.
        $html = $this->actingAs($this->admin())->get(route('settings.edit'))->assertOk()->getContent();

        $this->assertStringNotContainsString('tool_name', $html);
        $this->assertStringNotContainsString('Tool name', $html);
        $form = substr($html, strpos($html, '<form method="POST" action="'.route('settings.update').'"'));
        preg_match('/<(input|select|textarea)\b(?![^>]*type="hidden")[^>]*\bname="([^"]+)"/', $form, $first);
        $this->assertSame('timezone', $first[2]);
    }

    public function test_a_posted_tool_name_is_ignored(): void
    {
        $this->actingAs($this->admin())->put(route('settings.update'), [
            'tool_name' => 'Hijacked Name',
            'timezone' => 'America/New_York',
            'time_format' => 'm/d/Y',
            'response_due_date' => '2026-05-15T10:00',
            'response_due_date_format' => 'j F',
        ])->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'));

        $this->assertNull(Setting::find('tool_name'));
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('VS Connect')->assertDontSee('Hijacked Name');
    }

    public function test_admin_can_update_settings(): void
    {
        $this->actingAs($this->admin())->put(route('settings.update'), [
            'timezone' => 'America/New_York',
            'time_format' => 'm/d/Y',
            'response_due_date' => '2026-05-15T10:00',
            'response_due_date_format' => 'j F',
        ])->assertRedirect(route('settings.edit'));

        $this->assertSame('America/New_York', Setting::get('timezone'));
        $this->assertSame('m/d/Y', Setting::get('time_format'));
        $this->assertSame('2026-05-15T10:00', Setting::get('response_due_date'));
        $this->assertSame('j F', Setting::get('response_due_date_format'));
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->admin())->from(route('settings.edit'))->put(route('settings.update'), [
            'timezone' => 'Not/AZone',
            'time_format' => 'totally-made-up',
            'response_due_date' => 'not-a-date',
            'response_due_date_format' => 'Y-m-d; DROP',
        ])->assertSessionHasErrors(['timezone', 'time_format', 'response_due_date', 'response_due_date_format']);
    }

    public function test_time_format_setting_drives_the_volunteer_updated_column(): void
    {
        $volunteer = Volunteer::factory()->create(['status' => 'waiting']);
        $volunteer->update(['status' => 'approved']); // stamps status_updated_at

        Setting::set('time_format', 'Y-m-d');
        $expected = $volunteer->status_updated_at
            ->timezone(Setting::get('timezone', config('ivs.default_settings.timezone')))
            ->format('Y-m-d');

        $this->actingAs($this->admin())->get(route('volunteers.index'))
            ->assertOk()
            ->assertSee($expected);
    }

    public function test_european_and_iso_formats_are_offered_and_the_us_ones_and_default_stay(): void
    {
        // T-057: the US formats (and any saved value) stay valid; European and ISO are added.
        $formats = Setting::timeFormats();
        foreach (['M j, Y', 'F j, Y', 'm/d/Y', 'm/d/Y g:ia', 'M j, Y g:ia',
            'j M Y', 'j M Y H:i', 'j F Y', 'd/m/Y', 'd/m/Y H:i', 'd.m.Y', 'd.m.Y H:i', 'Y-m-d', 'Y-m-d H:i'] as $format) {
            $this->assertContains($format, $formats);
        }
        $this->assertSame(count($formats), count(array_unique($formats)));
        $this->assertContains(config('ivs.default_settings.time_format'), $formats);
        $this->assertSame('m/d/Y g:ia', config('ivs.default_settings.time_format'));
    }

    public function test_every_offered_format_validates_and_saves(): void
    {
        $admin = $this->admin();
        foreach (Setting::timeFormats() as $format) {
            $this->actingAs($admin)->put(route('settings.update'), [
                'timezone' => 'Europe/Berlin',
                'time_format' => $format,
                'response_due_date' => '2026-05-15T10:00',
                'response_due_date_format' => 'F j',
            ])->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'));
            $this->assertSame($format, Setting::get('time_format'));
        }
    }

    public function test_date_format_options_are_grouped_and_numeric_ones_say_which_part_is_which(): void
    {
        // 6 May: the day and month are both under 13, the case a bare preview can't settle.
        $this->travelTo(Carbon::parse('2026-05-06 14:05:00'));
        Setting::set('timezone', 'UTC'); // previews use the Settings timezone (T-059)
        Setting::set('time_format', 'd/m/Y');

        $html = preg_replace('/\s+/', ' ', $this->actingAs($this->admin())->get(route('settings.edit'))->assertOk()->getContent());

        $this->assertStringContainsString('<label for="time_format" class="block text-sm/6 font-medium text-gray-900 dark:text-gray-100">Date format</label>', $html);
        $this->assertMatchesRegularExpression('/<select id="time_format" name="time_format" aria-describedby="time_format-help"/', $html);
        foreach (['United States', 'European', 'International (ISO)'] as $group) {
            $this->assertStringContainsString('<optgroup label="'.$group.'">', $html);
        }
        foreach ([
            'm/d/Y' => '05/06/2026 (month/day/year)',
            'm/d/Y g:ia' => '05/06/2026 2:05pm (month/day/year)',
            // Short and full month names look the same in May, so those labels say which.
            'M j, Y' => 'May 6, 2026 (short month name)',
            'F j, Y' => 'May 6, 2026 (full month name)',
            'j M Y' => '6 May 2026 (short month name)',
            'd/m/Y' => '06/05/2026 (day/month/year)',
            'd/m/Y H:i' => '06/05/2026 14:05 (day/month/year)',
            'd.m.Y H:i' => '06.05.2026 14:05 (day.month.year)',
            'j M Y H:i' => '6 May 2026 14:05',
            'j F Y' => '6 May 2026 (full month name)',
            'Y-m-d H:i' => '2026-05-06 14:05 (year-month-day)',
        ] as $format => $label) {
            $this->assertMatchesRegularExpression('#<option value="'.preg_quote($format, '#').'"( selected)?\\s*>'.preg_quote($label, '#').'</option>#', $html, $format);
        }
        $this->assertMatchesRegularExpression('#<option value="d/m/Y" selected\\s*>#', $html);
        // Every label is unique, so no two options read the same.
        preg_match_all('#<option value="[^"]*"[^>]*>([^<]*)</option>#', $html, $m);
        $this->assertSame(count($m[1]), count(array_unique($m[1])));

        // On other dates the month names differ, and no extra hint is added.
        $this->travelTo(Carbon::parse('2026-12-13 09:30:00'));
        $html = $this->actingAs($this->admin())->get(route('settings.edit'))->getContent();
        $this->assertMatchesRegularExpression('#<option value="F j, Y"\\s*>December 13, 2026</option>#', $html);
        $this->assertMatchesRegularExpression('#<option value="d/m/Y H:i"\\s*>13/12/2026 09:30 \\(day/month/year\\)</option>#', $html);
    }

    public function test_european_formats_render_in_the_volunteers_list_activity_log_emails_and_share_page(): void
    {
        $this->travelTo(Carbon::parse('2026-05-06 12:05:00', 'UTC'));
        Setting::set('timezone', 'Europe/Berlin'); // UTC+2 in May
        Setting::set('time_format', 'd.m.Y H:i');
        $department = Department::factory()->create(['share_token' => 'tok']);
        $volunteer = Volunteer::factory()->for(Congregation::factory())->create(['status' => 'waiting']);
        $volunteer->update(['status' => 'approved']);
        $volunteer->departments()->attach($department);

        $admin = $this->admin();
        // The Volunteers page's "Status updated" is the date only since T-098.
        $this->actingAs($admin)->get(route('volunteers.index'))->assertOk()
            ->assertSee('<time datetime="2026-05-06">06.05.2026</time>', false)->assertDontSee('06.05.2026 14:05');
        $this->actingAs($admin)->get(route('activity.index'))->assertOk()->assertSee('06.05.2026 14:05');

        Setting::set('time_format', 'd/m/Y H:i');
        $html = (new EmailGenerator)->volunteerListHtml(collect([$volunteer->fresh()->load('departments')]));
        $this->assertStringContainsString('(updated 06/05/2026)', $html); // date only (T-098)

        Setting::set('time_format', 'j F Y');
        $this->get('/o/tok')->assertOk()->assertSee('(updated 6 May 2026)', false);
    }

    /** T-058: the {{ response_due_date }} format's options and their previews. */
    public function test_response_due_date_format_offers_yearless_and_all_date_formats_previewing_the_saved_date(): void
    {
        $this->assertSame('F j', config('ivs.default_settings.response_due_date_format'));
        $this->assertSame(array_merge(['F j', 'j F'], Setting::timeFormats()), Setting::responseDueDateFormats());
        // "Last updated" dates need a year, so the yearless ones stay out of Date format.
        $this->assertNotContains('F j', Setting::timeFormats());

        $this->travelTo(Carbon::parse('2026-12-13 09:30:00'));
        Setting::set('response_due_date', '2026-05-06T18:00'); // previews use this, not today
        $html = preg_replace('/\s+/', ' ', $this->actingAs($this->admin())->get(route('settings.edit'))->assertOk()->getContent());

        $this->assertStringContainsString('<label for="response_due_date_format" class="block text-sm/6 font-medium text-gray-900 dark:text-gray-100">Response due date format</label>', $html);
        $this->assertMatchesRegularExpression('/<select id="response_due_date_format" name="response_due_date_format" aria-describedby="response_due_date_format-help"/', $html);
        $this->assertStringContainsString('<p id="response_due_date_format-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">How {{ response_due_date }} appears in emails.</p>', $html);
        $this->assertStringContainsString('in the response due date format below.', $html);
        $this->assertStringContainsString('How dates appear in the tool and in the volunteer lists in emails. If the format includes a time, the time is shown only in the activity log and contact history.', $html);

        $select = substr($html, strpos($html, '<select id="response_due_date_format"'));
        $select = substr($select, 0, strpos($select, '</select>'));
        $this->assertStringContainsString('<optgroup label="No year">', $select);
        $this->assertStringContainsString('<optgroup label="European">', $select);
        foreach ([
            'F j' => 'May 6 (month and day, no year)',
            'j F' => '6 May (day and month, no year)',
            'd/m/Y' => '06/05/2026 (day/month/year)',
            'm/d/Y g:ia' => '05/06/2026 6:00pm (month/day/year)',
            'd.m.Y H:i' => '06.05.2026 18:00 (day.month.year)',
        ] as $format => $label) {
            $this->assertMatchesRegularExpression('#<option value="'.preg_quote($format, '#').'"( selected)?\s*>'.preg_quote($label, '#').'</option>#', $select, $format);
        }
        $this->assertMatchesRegularExpression('#<option value="F j" selected\s*>#', $select); // the default
        preg_match_all('#<option value="[^"]*"[^>]*>([^<]*)</option>#', $select, $m);
        $this->assertSame(count($m[1]), count(array_unique($m[1])));
    }

    public function test_date_format_previews_use_the_saved_timezone(): void
    {
        // T-059: 23:30 UTC on 13 Dec is already 12:30 on 14 Dec in Auckland (UTC+13).
        $this->travelTo(Carbon::parse('2026-12-13 23:30:00', 'UTC'));
        Setting::set('timezone', 'Pacific/Auckland');
        Setting::set('response_due_date', ''); // no saved due date: its previews show "now" too

        $html = preg_replace('/\s+/', ' ', $this->actingAs($this->admin())->get(route('settings.edit'))->assertOk()->getContent());
        [$dateFormat, $dueFormat] = array_map(
            fn (string $id) => substr($html, strpos($html, '<select id="'.$id.'"'), strpos(substr($html, strpos($html, '<select id="'.$id.'"')), '</select>')),
            ['time_format', 'response_due_date_format'],
        );

        $this->assertMatchesRegularExpression('#<option value="m/d/Y g:ia"[^>]*>12/14/2026 12:30pm \(month/day/year\)</option>#', $dateFormat);
        $this->assertMatchesRegularExpression('#<option value="d/m/Y H:i"[^>]*>14/12/2026 12:30 \(day/month/year\)</option>#', $dateFormat);
        $this->assertStringNotContainsString('13/12/2026', $dateFormat);
        $this->assertMatchesRegularExpression('#<option value="F j"[^>]*>December 14 \(month and day, no year\)</option>#', $dueFormat);

        // A saved due date is still previewed as entered (wall-clock), not shifted.
        Setting::set('response_due_date', '2026-05-15T10:00');
        $html = $this->actingAs($this->admin())->get(route('settings.edit'))->getContent();
        $this->assertMatchesRegularExpression('#<option value="d.m.Y H:i"[^>]*>15.05.2026 10:00 \(day.month.year\)</option>#', $html);
    }
}
