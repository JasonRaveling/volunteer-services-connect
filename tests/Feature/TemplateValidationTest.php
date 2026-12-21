<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** T-081: readable template error messages, and a body with no text can't be saved. */
class TemplateValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        EmailTemplate::create(['user_id' => $this->user->id, 'type' => 'boe', 'subject' => 'Old BOE', 'body_html' => '<p>Old BOE body</p>']);
        EmailTemplate::create(['user_id' => $this->user->id, 'type' => 'overseer', 'subject' => 'Old OV', 'body_html' => '<p>Old OV body</p>']);
    }

    private function save(array $overrides): TestResponse
    {
        return $this->actingAs($this->user)->from(route('templates.edit'))
            ->put(route('templates.update'), array_merge([
                'boe_subject' => 'BOE subject', 'boe_body' => '<p>BOE body</p>',
                'overseer_subject' => 'OV subject', 'overseer_body' => '<p>OV body</p>',
            ], $overrides));
    }

    private function assertUnchanged(): void
    {
        $this->assertDatabaseHas('email_templates', ['user_id' => $this->user->id, 'type' => 'boe', 'subject' => 'Old BOE', 'body_html' => '<p>Old BOE body</p>']);
        $this->assertDatabaseHas('email_templates', ['user_id' => $this->user->id, 'type' => 'overseer', 'subject' => 'Old OV', 'body_html' => '<p>Old OV body</p>']);
    }

    /** @return array<string, array{0: array<string, string>, 1: string, 2: string}> */
    public static function messages(): array
    {
        return [
            'BOE subject missing' => [['boe_subject' => ''], 'boe_subject', 'Enter a subject for the Bodies of Elders email.'],
            'Overseer subject missing' => [['overseer_subject' => ''], 'overseer_subject', 'Enter a subject for the Overseers email.'],
            'BOE subject too long' => [['boe_subject' => str_repeat('a', 256)], 'boe_subject', 'Use 255 characters or fewer for the Bodies of Elders subject.'],
            'Overseer subject too long' => [['overseer_subject' => str_repeat('a', 256)], 'overseer_subject', 'Use 255 characters or fewer for the Overseers subject.'],
            'BOE body empty' => [['boe_body' => '<p><br></p>'], 'boe_body', "Write the body of the Bodies of Elders email. It can't be empty."],
            'Overseer body empty' => [['overseer_body' => ''], 'overseer_body', "Write the body of the Overseers email. It can't be empty."],
            'BOE body too long' => [['boe_body' => '<p>'.str_repeat('a', 100_001).'</p>'], 'boe_body', 'The Bodies of Elders body is too long. Use 100,000 characters or fewer, including formatting.'],
            'Subject not text' => [['boe_subject' => ['x']], 'boe_subject', 'The Bodies of Elders subject field must be a string.'],
        ];
    }

    #[DataProvider('messages')]
    public function test_each_error_names_the_field_as_the_page_does(array $input, string $field, string $message): void
    {
        $this->save($input)->assertRedirect(route('templates.edit'))
            ->assertSessionHasErrors([$field => $message]);
        $this->assertUnchanged();
    }

    /** @return array<string, array{0: string}> */
    public static function emptyBodies(): array
    {
        return [
            'nothing' => [''],
            'cleared editor' => ['<p><br></p>'],
            'several empty lines' => ['<p><br></p><p><br></p><p><br></p>'],
            'spaces' => ['<p>   </p>'],
            'non-breaking spaces' => ['<p>&nbsp;&nbsp;</p>'],
            'raw nbsp and zero-width space' => ["<p>\u{00A0}\u{200B}\u{FEFF}</p>"],
            'empty heading' => ['<h1><br></h1>'],
            'empty list item' => ['<ol><li data-list="bullet"><br></li></ol>'],
            'empty bold' => ['<p><strong> </strong><em></em></p>'],
            'link with no text' => ['<p><a href="https://example.org"></a></p>'],
            'only a script' => ['<script>alert(1)</script>'],
            'whitespace and newlines' => ["\n\t "],
        ];
    }

    #[DataProvider('emptyBodies')]
    public function test_a_body_with_no_text_is_rejected(string $body): void
    {
        $this->save(['boe_body' => $body])
            ->assertSessionHasErrors(['boe_body' => "Write the body of the Bodies of Elders email. It can't be empty."]);
        $this->assertUnchanged();
    }

    public function test_bodies_with_text_still_save_and_are_sanitised(): void
    {
        $this->save([
            'boe_body' => '<p><br></p><p>Dear brothers, {{ volunteer_list }}</p><script>alert(1)</script>',
            'overseer_body' => '<p>&nbsp;0</p>', // a single visible character counts
        ])->assertRedirect(route('templates.edit'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('email_templates', ['user_id' => $this->user->id, 'type' => 'boe', 'body_html' => '<p><br /></p><p>Dear brothers, {{ volunteer_list }}</p>']);
        $this->assertDatabaseHas('email_templates', ['user_id' => $this->user->id, 'type' => 'overseer', 'body_html' => "<p>\u{00A0}0</p>"]);
    }

    public function test_errors_are_in_the_summary_and_tied_to_their_fields(): void
    {
        $this->save(['boe_subject' => '', 'overseer_body' => '<p><br></p>']);
        $html = $this->get(route('templates.edit'))->assertOk()->getContent();

        // Summary links: the subject input, and the overseer editor (template-editor.js gives it this id).
        $this->assertStringContainsString('<a href="#boe_subject" class="', $html);
        $this->assertStringContainsString('>Enter a subject for the Bodies of Elders email.</a>', $html);
        $this->assertStringContainsString('<a href="#overseer-body" class="', $html);
        $this->assertStringContainsString('>Write the body of the Overseers email. It can&#039;t be empty.</a>', $html);

        // The subject field: invalid, described by its error first.
        $this->assertMatchesRegularExpression('/<input[^>]*id="boe_subject"[^>]*aria-describedby="boe_subject-error[^"]*"\s+aria-invalid="true"/', $html);
        $this->assertStringContainsString('id="boe_subject-error"', $html);

        // The body: the error paragraph the editor script links with aria-describedby / aria-invalid.
        $this->assertMatchesRegularExpression('/<p id="overseer-body-error" data-editor-body-error[^>]*>Write the body of the Overseers email\. It can&#039;t be empty\.<\/p>/', $html);
    }
}
