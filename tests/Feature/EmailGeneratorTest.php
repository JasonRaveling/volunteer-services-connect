<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use App\Support\HtmlFragment;
use App\Support\TemplateSanitizer;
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

    public function test_block_token_inside_an_attribute_is_removed_and_the_link_stays_valid(): void
    {
        $list = '<h3 style="color:#000">Approved</h3><ul><li>Zoë O&#039;Brien</li></ul>';
        $generator = new EmailGenerator;

        foreach (['https://x.test/{{volunteer_list}}' => 'https://x.test/', 'mailto:{{volunteer_list}}' => 'mailto:'] as $href => $expected) {
            $template = TemplateSanitizer::clean('<p><a href="'.$href.'">Sign up</a></p>');
            $this->assertStringContainsString('{{volunteer_list}}', $template, 'the sanitiser keeps the token in the href');

            $out = $generator->render($template, ['volunteer_list' => $list]);

            $this->assertSame('<p><a href="'.$expected.'">Sign up</a></p>', $out);
            $this->assertNoTagInsideAttributes($out);
        }
    }

    public function test_text_tokens_still_work_inside_attributes_escaped(): void
    {
        $out = (new EmailGenerator)->render('<a href="https://x.test/?n={{congregation_name}}" title="{{ congregation_name }}">x</a>', [
            'congregation_name' => 'A "B" <c>',
        ]);

        $this->assertSame('<a href="https://x.test/?n=A &quot;B&quot; &lt;c&gt;" title="A &quot;B&quot; &lt;c&gt;">x</a>', $out);
    }

    public function test_block_token_in_text_and_attribute_together(): void
    {
        $list = '<h3 style="color:#000">Approved</h3><ul><li>Ann</li></ul>';
        $template = TemplateSanitizer::clean(
            '<h2>Hello {{ congregation_name }}</h2>'
            .'<p>Details at <a href="https://x.test/{{volunteer_list}}">our site</a>.</p>'
            .'<p>{{ volunteer_list }}</p>'
        );

        $out = (new EmailGenerator)->render($template, ['congregation_name' => 'Ely', 'volunteer_list' => $list]);

        $this->assertStringContainsString('<h2>Hello Ely</h2>', $out);
        $this->assertStringContainsString('<a href="https://x.test/">our site</a>', $out);
        $this->assertSame(1, substr_count($out, $list), 'the list is inserted once, in the text');
        $this->assertNoTagInsideAttributes($out);

        // Heading and list structure survive parsing.
        [$doc] = HtmlFragment::load($out);
        $this->assertSame(1, $doc->getElementsByTagName('h2')->length);
        $this->assertSame(1, $doc->getElementsByTagName('h3')->length);
        $this->assertSame(1, $doc->getElementsByTagName('ul')->length);
        $this->assertSame('https://x.test/', $doc->getElementsByTagName('a')->item(0)->getAttribute('href'));
    }

    public function test_rendering_without_tokens_in_attributes_is_unchanged(): void
    {
        $template = '<p>Hi {{ congregation_name }},</p><p>{{ volunteer_list }}</p><p><a href="https://x.test/">x</a> &lt;b&gt;</p>';
        $tokens = ['congregation_name' => 'Ely & Co', 'volunteer_list' => '<ul><li>x</li></ul>'];

        $this->assertSame(
            '<p>Hi Ely &amp; Co,</p><p><ul><li>x</li></ul></p><p><a href="https://x.test/">x</a> &lt;b&gt;</p>',
            (new EmailGenerator)->render($template, $tokens)
        );
    }

    /** No attribute value contains a raw `<` (a broken-out tag). */
    private function assertNoTagInsideAttributes(string $html): void
    {
        preg_match_all('/=\s*"([^"]*)"/', $html, $values);
        foreach ($values[1] as $value) {
            $this->assertStringNotContainsString('<', $value);
        }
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
