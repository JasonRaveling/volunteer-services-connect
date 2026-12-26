<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use App\Support\TemplateSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Template bodies are sanitised with an allow-list (D-004, F-03). */
class TemplateSanitizingTest extends TestCase
{
    use RefreshDatabase;

    /** Roughly what Quill 2 produces for the toolbar's formats (and pasted headings/quotes). */
    private const QUILL_HTML = '<h2>Heading</h2><p>Hello <strong>bold</strong> <em>italic</em> <u>under</u> <s>strike</s>,</p>'
        .'<ol><li data-list="bullet"><span class="ql-ui"></span>bullet item</li>'
        .'<li data-list="ordered" class="ql-indent-1">numbered item</li></ol>'
        .'<blockquote>quoted</blockquote><p class="ql-align-center">'
        .'<a href="https://example.org/page" rel="noopener noreferrer" target="_blank">a link</a> and '
        .'<a href="mailto:desk&#64;example.org">mail us</a><br></p>'
        .'<p>Due {{ response_due_date }} for {{ congregation_name }}</p>{{ volunteer_list }}';

    private function save(User $user, string $boeBody, string $overseerBody = '<p>ok</p>')
    {
        return $this->actingAs($user)->from(route('templates.edit'))->put(route('templates.update'), [
            'boe_subject' => 'Subject', 'boe_body' => $boeBody,
            'overseer_subject' => 'Subject', 'overseer_body' => $overseerBody,
        ]);
    }

    private function storedBody(User $user, string $type = 'boe'): string
    {
        // Read the raw column, bypassing the model's read-time sanitising.
        return DB::table('email_templates')->where('user_id', $user->id)->where('type', $type)->value('body_html');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> payload, must-not-contain, kept text */
    public static function vectors(): array
    {
        return [
            'script element' => ['<p>Hi</p><script>alert(1)</script>', '<script', 'Hi'],
            'event handler' => ['<p onclick="alert(1)">Click</p>', 'onclick', 'Click'],
            'img onerror' => ['<p>Pic<img src="x" onerror="alert(1)"></p>', 'onerror', 'Pic'],
            'javascript url' => ['<p><a href="javascript:alert(1)">Link text</a></p>', 'javascript:', 'Link text'],
            'data url' => ['<p><a href="data:text/html,hi">Data link</a></p>', 'data:', 'Data link'],
            'iframe' => ['<p>Frame</p><iframe src="https://evil.example"></iframe>', '<iframe', 'Frame'],
            'style attribute' => ['<p style="position:fixed;inset:0">Styled</p>', 'style=', 'Styled'],
            'style element' => ['<style>body{display:none}</style><p>Body</p>', '<style', 'Body'],
            'layout class' => ['<p class="position-fixed d-none vh-100">Classy</p>', 'position-fixed', 'Classy'],
            'form' => ['<p>Form</p><form action="https://evil.example"><input name="x"></form>', '<form', 'Form'],
        ];
    }

    #[DataProvider('vectors')]
    public function test_dangerous_markup_is_stripped_on_save(string $payload, string $forbidden, string $kept): void
    {
        $user = User::factory()->create();

        $this->save($user, $payload)->assertSessionHasNoErrors()->assertRedirect(route('templates.edit'));

        $stored = $this->storedBody($user);
        $this->assertStringNotContainsStringIgnoringCase($forbidden, $stored);
        $this->assertStringContainsString($kept, $stored); // text (incl. link text) survives
    }

    public function test_quill_formatting_and_tokens_survive_a_save_and_load_round_trip(): void
    {
        $user = User::factory()->create();

        $this->save($user, self::QUILL_HTML)->assertSessionHasNoErrors();

        // Normalised: Quill's flat data-list list becomes real ul/ol (T-023) and <br> becomes
        // <br />. Everything else, including the tokens, is kept, and the result is stable.
        $expected = str_replace(
            ['<br>', '<ol><li data-list="bullet"><span class="ql-ui"></span>bullet item</li><li data-list="ordered" class="ql-indent-1">numbered item</li></ol>'],
            ['<br />', '<ul><li>bullet item<ol><li>numbered item</li></ol></li></ul>'],
            self::QUILL_HTML,
        );
        $this->assertSame($expected, $this->storedBody($user));
        $this->assertSame($expected, TemplateSanitizer::clean($expected));

        $this->actingAs($user)->get(route('templates.edit'))
            ->assertOk()
            ->assertSee($expected, false);
    }

    public function test_default_templates_are_unchanged_by_the_sanitiser(): void
    {
        foreach (config('ivs.default_templates') as $template) {
            $this->assertSame($template['body_html'], TemplateSanitizer::clean($template['body_html']));
        }
    }

    public function test_dashboard_output_for_the_default_template_is_unchanged(): void
    {
        $user = User::factory()->create();
        Setting::set('response_due_date', ''); // keeps the expected output free of date formatting
        $congregation = Congregation::factory()->create(['name' => 'Ely']);
        Volunteer::factory()->for($congregation)->create(['first_name' => 'John', 'last_name' => 'Smith', 'status' => 'waiting']);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        $generator = new EmailGenerator;
        $expected = $generator->render(config('ivs.default_templates.boe.body_html'), [
            'congregation_name' => 'Ely',
            'response_due_date' => '',
            'volunteer_list' => $generator->volunteerListHtml(Volunteer::with('departments')->get(), withDates: false), // BOE: no dates (T-106)
        ]);
        $this->assertStringContainsString($expected, $html);
    }

    public function test_bodies_stored_before_sanitising_are_cleaned_when_read(): void
    {
        $user = User::factory()->create();
        $template = EmailTemplate::create(['user_id' => $user->id, 'type' => 'boe', 'subject' => 'Legacy', 'body_html' => '<p>x</p>']);
        EmailTemplate::create(['user_id' => $user->id, 'type' => 'overseer', 'subject' => 'Legacy', 'body_html' => '<p>y</p>']);
        // Simulate a row written before this change.
        DB::table('email_templates')->where('id', $template->id)
            ->update(['body_html' => '<p onmouseover="alert(1)">Legacy body</p><script>alert(2)</script>{{ volunteer_list }}']);

        $this->assertSame('<p>Legacy body</p>{{ volunteer_list }}', $template->fresh()->body_html);

        $this->actingAs($user)->get(route('templates.edit'))
            ->assertOk()
            ->assertSee('Legacy body')
            ->assertDontSee('onmouseover', false)
            ->assertDontSee('alert(2)', false);

        Volunteer::factory()->for(Congregation::factory())->create();
        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Legacy body')
            ->assertDontSee('onmouseover', false)
            ->assertDontSee('alert(2)', false);
    }

    public function test_a_body_that_is_only_script_counts_as_empty(): void
    {
        $user = User::factory()->create();

        $this->save($user, '<script>alert(1)</script>')->assertSessionHasErrors('boe_body');
    }

    public function test_a_failed_save_does_not_echo_raw_input_into_the_editor(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('templates.edit'))->followingRedirects()
            ->put(route('templates.update'), [
                'boe_subject' => '', // fails validation, so old() input is shown
                'boe_body' => '<p>Kept text</p><img src="x" onerror="alert(1)">',
                'overseer_subject' => 'Subject', 'overseer_body' => '<p>ok</p>',
            ])
            ->assertOk()
            ->assertSee('Kept text')
            ->assertDontSee('onerror', false);
    }

    public function test_array_or_oversized_bodies_are_rejected_not_truncated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('templates.edit'))->put(route('templates.update'), [
            'boe_subject' => 'S', 'boe_body' => ['<p>x</p>'],
            'overseer_subject' => 'S', 'overseer_body' => '<p>'.str_repeat('a', TemplateSanitizer::MAX_LENGTH).'</p>',
        ])->assertSessionHasErrors(['boe_body', 'overseer_body']);

        $this->assertSame(0, EmailTemplate::where('user_id', $user->id)->count());
    }

    /** @return array<string, array{0: string, 1: string}> pasted markup => stored markup */
    public static function unwrapped(): array
    {
        return [
            'h4 keeps its text' => ['<h4>Pasted H4 text</h4><p>after</p>', 'Pasted H4 text<p>after</p>'],
            'superscript ordinal from Word' => ['<p>May 1<sup>st</sup></p>', '<p>May 1st</p>'],
            'subscript' => ['<p>H<sub>2</sub>O</p>', '<p>H2O</p>'],
            'code block' => ['<pre><code>code line</code></pre>', 'code line'],
            'div and font wrappers' => ['<div><font face="Arial">wrapped</font></div>', 'wrapped'],
            'table cells' => ['<table><tr><td>cell</td></tr></table>', 'cell'],
            'Word o:p markers' => ['<p class="MsoNormal">word<o:p></o:p></p>', '<p>word</p>'],
            'attributes on unwrapped tags go too' => ['<p><sup onclick="alert(1)" style="color:red">x</sup></p>', '<p>x</p>'],
        ];
    }

    #[DataProvider('unwrapped')]
    public function test_harmless_pasted_tags_are_unwrapped_and_their_text_is_kept(string $pasted, string $expected): void
    {
        $user = User::factory()->create();

        $this->save($user, $pasted)->assertSessionHasNoErrors();

        $this->assertSame($expected, $this->storedBody($user));
    }

    public function test_dangerous_elements_are_still_dropped_with_their_contents(): void
    {
        $clean = TemplateSanitizer::clean(
            '<div>ok<script>alert("script text")</script><style>.x{}</style><textarea>area text</textarea>'
            .'<iframe>frame text</iframe><svg><text>svg text</text></svg><select><option>opt</option></select></div>'
        );

        $this->assertSame('ok', $clean);
    }

    public function test_tel_links_are_kept_and_other_schemes_become_plain_text(): void
    {
        $clean = TemplateSanitizer::clean('<p><a href="tel:+15551234567">Call the desk</a> <a href="sms:+1555">Text us</a></p>');

        $this->assertSame('<p><a href="tel:&#43;15551234567">Call the desk</a> Text us</p>', $clean); // href-less link unwrapped (T-024)
    }
}
