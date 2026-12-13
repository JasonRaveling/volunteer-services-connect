<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_render_escapes_text_tokens_but_not_the_volunteer_list(): void
    {
        $out = (new EmailGenerator)->render('Hi {{ congregation_name }} {{ volunteer_list }} {{ unknown }}', [
            'congregation_name' => '<b>Ely</b>',
            'volunteer_list' => '<ul><li>x</li></ul>',
        ]);

        $this->assertStringContainsString('Hi &lt;b&gt;Ely&lt;/b&gt;', $out); // text token escaped
        $this->assertStringContainsString('<ul><li>x</li></ul>', $out);       // list inserted raw
        $this->assertStringContainsString('{{ unknown }}', $out);             // unknown token left alone
    }

    public function test_volunteer_list_groups_by_status_in_order(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);

        $approved = Volunteer::factory()->for(Congregation::factory())->create(['first_name' => 'Amy', 'last_name' => 'Approved', 'status' => 'approved', 'notes_public' => 'Weekends only']);
        $waiting = Volunteer::factory()->for(Congregation::factory())->create(['first_name' => 'Wendy', 'last_name' => 'Waiting', 'status' => 'waiting']);
        $approved->departments()->attach($department);
        $waiting->departments()->attach($department);

        $html = (new EmailGenerator)->volunteerListHtml(Volunteer::with('departments')->get());

        $this->assertStringContainsString('Awaiting Approval', $html);
        $this->assertStringContainsString('Approved', $html);
        $this->assertStringContainsString('Amy Approved (Parking)', $html);
        $this->assertStringContainsString('Weekends only', $html);
        // "waiting" is ordered before "approved" (config status_order)
        $this->assertLessThan(strpos($html, 'Amy Approved'), strpos($html, 'Wendy Waiting'));
    }

    public function test_recipient_line_formats_overseers_with_emails(): void
    {
        $department = Department::factory()->create();
        $department->overseers()->create(['name' => 'Bro Anderson', 'email' => 'a@example.com']);
        $department->overseers()->create(['name' => 'Bro NoEmail', 'email' => null]); // skipped
        $department->overseers()->create(['name' => 'Bro Carlson', 'email' => 'c@example.com']);

        $line = (new EmailGenerator)->recipientLine($department->overseers()->get());

        $this->assertSame('"Bro Anderson" <a@example.com>, "Bro Carlson" <c@example.com>', $line);
    }
}
