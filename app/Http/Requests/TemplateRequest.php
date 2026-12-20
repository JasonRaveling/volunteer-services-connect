<?php

namespace App\Http\Requests;

use App\Support\TemplateSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class TemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Shown in messages: the card titles on the page, without their descriptions. */
    private const TYPE_NAMES = ['boe' => 'Bodies of Elders', 'overseer' => 'Overseers'];

    /**
     * Sanitise the bodies before validating, so "required" applies to what would be
     * stored (a body that is only a <script> counts as empty). A body with no visible
     * text, such as the editor's cleared state <p><br></p>, counts as empty too (T-081).
     */
    protected function prepareForValidation(): void
    {
        foreach (['boe_body', 'overseer_body'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && mb_strlen($value) <= TemplateSanitizer::MAX_LENGTH) {
                $clean = TemplateSanitizer::clean($value);
                $this->merge([$field => self::hasText($clean) ? $clean : '']);
            }
        }
    }

    /** Any visible character once tags, entities and whitespace (incl. nbsp, zero-width) go. */
    private static function hasText(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $text) !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'boe_subject' => ['required', 'string', 'max:255'],
            'boe_body' => ['required', 'string', 'max:'.TemplateSanitizer::MAX_LENGTH],
            'overseer_subject' => ['required', 'string', 'max:255'],
            'overseer_body' => ['required', 'string', 'max:'.TemplateSanitizer::MAX_LENGTH],
        ];
    }

    /**
     * Names for any other rule's default message, matching what's on the page: each card
     * (titled by type) has a "Subject" field and a "Body" editor.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];
        foreach (self::TYPE_NAMES as $type => $name) {
            $names["{$type}_subject"] = "{$name} subject";
            $names["{$type}_body"] = "{$name} body";
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $max = number_format(TemplateSanitizer::MAX_LENGTH);
        $messages = [];
        foreach (self::TYPE_NAMES as $type => $name) {
            $messages["{$type}_subject.required"] = "Enter a subject for the {$name} email.";
            $messages["{$type}_subject.max"] = "Use 255 characters or fewer for the {$name} subject.";
            $messages["{$type}_body.required"] = "Write the body of the {$name} email. It can't be empty.";
            $messages["{$type}_body.max"] = "The {$name} body is too long. Use {$max} characters or fewer, including formatting.";
        }

        return $messages;
    }
}
