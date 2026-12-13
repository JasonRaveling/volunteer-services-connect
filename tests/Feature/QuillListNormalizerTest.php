<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\TemplateSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Quill 2's flat data-list lists become real ul/ol markup (T-023). */
class QuillListNormalizerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> Quill markup => expected stored markup */
    public static function lists(): array
    {
        return [
            'bullet list' => [
                '<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>one</li><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>two</li></ol>',
                '<ul><li>one</li><li>two</li></ul>',
            ],
            'numbered list' => [
                '<ol><li data-list="ordered"><span class="ql-ui" contenteditable="false"></span>one</li><li data-list="ordered">two</li></ol>',
                '<ol><li>one</li><li>two</li></ol>',
            ],
            'mixed at the top level' => [
                '<ol><li data-list="bullet">dot</li><li data-list="ordered">first</li><li data-list="ordered">second</li><li data-list="bullet">dot again</li></ol>',
                '<ul><li>dot</li></ul><ol><li>first</li><li>second</li></ol><ul><li>dot again</li></ul>',
            ],
            'nested and mixed' => [
                '<ol><li data-list="bullet">a</li><li data-list="bullet" class="ql-indent-1">a.1</li>'
                    .'<li data-list="ordered" class="ql-indent-1">a.n1</li><li data-list="bullet" class="ql-indent-2">deep</li>'
                    .'<li data-list="bullet">b</li></ol>',
                '<ul><li>a<ul><li>a.1</li></ul><ol><li>a.n1<ul><li>deep</li></ul></li></ol></li><li>b</li></ul>',
            ],
            'indented first item keeps its depth' => [
                '<ol><li data-list="bullet" class="ql-indent-1">orphan</li></ol>',
                '<ul><li><ul><li>orphan</li></ul></li></ul>',
            ],
            'other quill classes and formatting stay' => [
                '<ol><li data-list="ordered" class="ql-align-center ql-indent-0"><strong>bold</strong> {{ department_name }}</li></ol>',
                '<ol><li class="ql-align-center"><strong>bold</strong> {{ department_name }}</li></ol>',
            ],
            'semantic lists are left alone' => [
                '<ul><li>plain<ol><li>inner</li></ol></li></ul>',
                '<ul><li>plain<ol><li>inner</li></ol></li></ul>',
            ],
        ];
    }

    #[DataProvider('lists')]
    public function test_quill_lists_are_stored_as_real_lists(string $quill, string $expected): void
    {
        $clean = TemplateSanitizer::clean('<p>Intro</p>'.$quill.'<p>End</p>{{ volunteer_list }}');

        $this->assertSame('<p>Intro</p>'.$expected.'<p>End</p>{{ volunteer_list }}', $clean);
        $this->assertSame($clean, TemplateSanitizer::clean($clean)); // stable
    }

    public function test_unknown_data_list_values_become_bullets_and_no_attribute_survives(): void
    {
        $clean = TemplateSanitizer::clean('<ol><li data-list="x&quot; onclick=&quot;alert(1)">item</li></ol>');

        $this->assertSame('<ul><li>item</li></ul>', $clean);
    }

    public function test_text_with_entities_and_non_ascii_survives_normalising(): void
    {
        $clean = TemplateSanitizer::clean('<ol><li data-list="bullet">Café &amp; crème &lt;b&gt;</li></ol>');

        $this->assertSame('<ul><li>Café &amp; crème &lt;b&gt;</li></ul>', $clean);
    }

    public function test_saved_bulleted_and_numbered_lists_render_as_ul_and_ol_on_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('templates.update'), [
            'boe_subject' => 'S',
            'boe_body' => '<p>Hi</p><ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>Bring a badge</li>'
                .'<li data-list="ordered" class="ql-indent-1"><span class="ql-ui" contenteditable="false"></span>Step one</li></ol>{{ volunteer_list }}',
            'overseer_subject' => 'S', 'overseer_body' => '<p>ok</p>',
        ])->assertSessionHasNoErrors();

        Volunteer::factory()->for(Congregation::factory()->create(['name' => 'Ely']))->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<ul><li>Bring a badge<ol><li>Step one</li></ol></li></ul>', false)
            ->assertDontSee('data-list', false);

        // The editor gets the same semantic markup, which Quill reads back as bullets/numbers.
        $this->actingAs($user)->get(route('templates.edit'))
            ->assertOk()
            ->assertSee('<ul><li>Bring a badge<ol><li>Step one</li></ol></li></ul>', false);
    }

    public function test_lists_stored_before_this_change_are_converted_when_read(): void
    {
        $user = User::factory()->create();
        $template = EmailTemplate::create(['user_id' => $user->id, 'type' => 'boe', 'subject' => 'S', 'body_html' => '<p>x</p>']);
        DB::table('email_templates')->where('id', $template->id)
            ->update(['body_html' => '<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>old bullet</li></ol>']);

        $this->assertSame('<ul><li>old bullet</li></ul>', $template->fresh()->body_html);
    }
}
