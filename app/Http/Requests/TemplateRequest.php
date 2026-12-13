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

    /**
     * Sanitise the bodies before validating, so "required" applies to what would be
     * stored (a body that is only a <script> counts as empty).
     */
    protected function prepareForValidation(): void
    {
        foreach (['boe_body', 'overseer_body'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && mb_strlen($value) <= TemplateSanitizer::MAX_LENGTH) {
                $this->merge([$field => TemplateSanitizer::clean($value)]);
            }
        }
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
}
