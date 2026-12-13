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

/** Block tokens are never left inside links, and href-less links are unwrapped (T-024). */
class LinkTokenNormalizerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function cases(): array
    {
        return [
            'token at the end of a link' => [
                '<p>See <a href="https://example.org">our site{{ volunteer_list }}</a></p>',
                '<p>See <a href="https://example.org">our site</a>{{ volunteer_list }}</p>',
            ],
            'token is the whole link' => [
                '<p><a href="https://example.org">{{ volunteer_list }}</a></p>',
                '<p>{{ volunteer_list }}</p>',
            ],
            'token in the middle, inside bold' => [
                '<p><a href="https://example.org">before <strong>bold {{ volunteer_list }} after</strong> tail</a></p>',
                '<p><a href="https://example.org">before <strong>bold </strong></a>{{ volunteer_list }}<a href="https://example.org"><strong> after</strong> tail</a></p>',
            ],
            'two tokens in one link' => [
                '<p><a href="https://example.org">a{{ volunteer_list }}b{{volunteer_list}}c</a></p>',
                '<p><a href="https://example.org">a</a>{{ volunteer_list }}<a href="https://example.org">b</a>{{volunteer_list}}<a href="https://example.org">c</a></p>',
            ],
            'link without href is unwrapped' => [
                '<p><a>pasted {{ volunteer_list }}</a> and <a href="sms:+1555">text us</a></p>',
                '<p>pasted {{ volunteer_list }} and text us</p>',
            ],
            'text tokens may stay inside links' => [
                '<p><a href="https://example.org">{{ congregation_name }}</a></p>',
                '<p><a href="https://example.org">{{ congregation_name }}</a></p>',
            ],
            'a token after a link is untouched' => [
                '<p><a href="https://example.org" rel="noopener noreferrer" target="_blank">link</a> {{ volunteer_list }}</p>',
                '<p><a href="https://example.org" rel="noopener noreferrer" target="_blank">link</a> {{ volunteer_list }}</p>',
            ],
        ];
    }

    #[DataProvider('cases')]
    public function test_links_never_wrap_block_tokens(string $input, string $expected): void
    {
        $clean = TemplateSanitizer::clean($input);

        $this->assertSame($expected, $clean);
        $this->assertSame($clean, TemplateSanitizer::clean($clean)); // stable
    }

    public function test_an_existing_template_with_the_list_inside_a_link_renders_the_list_outside_it(): void
    {
        $user = User::factory()->create();
        $template = EmailTemplate::create(['user_id' => $user->id, 'type' => 'boe', 'subject' => 'S', 'body_html' => '<p>x</p>']);
        EmailTemplate::create(['user_id' => $user->id, 'type' => 'overseer', 'subject' => 'S', 'body_html' => '<p>y</p>']);
        // Stored before this fix: the editor put the token inside the preceding link.
        DB::table('email_templates')->where('id', $template->id)->update([
            'body_html' => '<p>Details on <a href="https://example.org" target="_blank">our page{{ volunteer_list }}</a></p>',
        ]);

        Volunteer::factory()->for(Congregation::factory()->create(['name' => 'Ely']))
            ->create(['first_name' => 'Listed', 'last_name' => 'Person', 'status' => 'waiting']);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        // The link closes before the generated list, and no link opens inside the list.
        $this->assertMatchesRegularExpression('/our page<\/a><p style=/', $html);
        $list = substr($html, strpos($html, 'our page</a>'), strpos($html, 'Listed Person') - strpos($html, 'our page</a>'));
        $this->assertStringNotContainsString('<a', $list);
        $this->assertStringContainsString('Listed Person', $html);
    }
}
